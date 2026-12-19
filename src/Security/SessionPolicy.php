<?php

declare(strict_types=1);

namespace PHPCensor\Security;

use Closure;
use PHPCensor\Common\Application\ConfigurationInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

use function max;
use function str_starts_with;
use function time;

final readonly class SessionPolicy
{
    public const string AUTH_TIME_KEY = 'php-censor-auth-time';
    public const string LAST_ACTIVITY_KEY = 'php-censor-last-activity';

    private Closure $clock;

    public function __construct(
        public bool $cookieSecure = false,
        public int $idleTimeout = 7200,
        public int $absoluteTimeout = 86400,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? time(...);
    }

    public static function fromConfiguration(ConfigurationInterface $configuration, ?Closure $clock = null): self
    {
        $prefix = 'php-censor.security.session.';
        $httpsUrl = str_starts_with((string) $configuration->get('php-censor.url', ''), 'https://');

        return new self(
            (bool) $configuration->get($prefix . 'cookie_secure', $httpsUrl),
            max(0, (int) $configuration->get($prefix . 'idle_timeout', 7200)),
            max(0, (int) $configuration->get($prefix . 'absolute_timeout', 86400)),
            $clock
        );
    }

    public function start(SessionInterface $session): void
    {
        $now = ($this->clock)();

        $session->set(self::AUTH_TIME_KEY, $now);
        $session->set(self::LAST_ACTIVITY_KEY, $now);
    }

    public function isExpired(SessionInterface $session): bool
    {
        $now = ($this->clock)();
        $authTime = (int) $session->get(self::AUTH_TIME_KEY, 0);
        $lastActivity = (int) $session->get(self::LAST_ACTIVITY_KEY, 0);

        if (0 === $authTime || 0 === $lastActivity) {
            $this->start($session);

            return false;
        }

        if ($this->absoluteTimeout > 0 && $now - $authTime > $this->absoluteTimeout) {
            return true;
        }

        if ($this->idleTimeout > 0 && $now - $lastActivity > $this->idleTimeout) {
            return true;
        }

        $session->set(self::LAST_ACTIVITY_KEY, $now);

        return false;
    }
}
