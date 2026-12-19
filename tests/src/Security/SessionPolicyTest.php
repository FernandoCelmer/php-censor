<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Security;

use PHPCensor\ArrayConfiguration;
use PHPCensor\Security\SessionPolicy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * @internal
 */
class SessionPolicyTest extends TestCase
{
    private int $now = 1_000_000;

    private function policy(int $idle = 100, int $absolute = 1000): SessionPolicy
    {
        return new SessionPolicy(true, $idle, $absolute, fn (): int => $this->now);
    }

    private function session(): Session
    {
        $session = new Session(new MockArraySessionStorage());
        $session->start();

        return $session;
    }

    public function testActivityWithinTheIdleTimeoutKeepsTheSession(): void
    {
        $policy = $this->policy();
        $session = $this->session();
        $policy->start($session);

        $this->now += 100;
        $this->assertFalse($policy->isExpired($session));

        $this->now += 100;
        $this->assertFalse($policy->isExpired($session));
    }

    public function testIdleSessionExpires(): void
    {
        $policy = $this->policy();
        $session = $this->session();
        $policy->start($session);

        $this->now += 101;

        $this->assertTrue($policy->isExpired($session));
    }

    public function testAbsoluteTimeoutExpiresAnActiveSession(): void
    {
        $policy = $this->policy();
        $session = $this->session();
        $policy->start($session);

        for ($i = 0; $i < 10; ++$i) {
            $this->now += 100;
            $this->assertFalse($policy->isExpired($session));
        }

        ++$this->now;

        $this->assertTrue($policy->isExpired($session));
    }

    public function testSessionWithoutTimestampsStartsNow(): void
    {
        $policy = $this->policy();
        $session = $this->session();

        $this->assertFalse($policy->isExpired($session));
        $this->assertSame($this->now, $session->get(SessionPolicy::AUTH_TIME_KEY));
    }

    public function testZeroDisablesATimeout(): void
    {
        $policy = $this->policy(0, 0);
        $session = $this->session();
        $policy->start($session);

        $this->now += 10_000_000;

        $this->assertFalse($policy->isExpired($session));
    }

    public function testSecureCookieFollowsTheUrlUnlessConfigured(): void
    {
        $https = new ArrayConfiguration(['php-censor' => ['url' => 'https://ci.example.com']]);
        $http = new ArrayConfiguration(['php-censor' => ['url' => 'http://ci.local']]);
        $forced = new ArrayConfiguration(['php-censor' => [
            'url' => 'http://ci.local',
            'security' => ['session' => ['cookie_secure' => true, 'idle_timeout' => 60, 'absolute_timeout' => 120]],
        ]]);

        $this->assertTrue(SessionPolicy::fromConfiguration($https)->cookieSecure);
        $this->assertFalse(SessionPolicy::fromConfiguration($http)->cookieSecure);
        $this->assertTrue(SessionPolicy::fromConfiguration($forced)->cookieSecure);
        $this->assertSame(60, SessionPolicy::fromConfiguration($forced)->idleTimeout);
        $this->assertSame(120, SessionPolicy::fromConfiguration($forced)->absoluteTimeout);
        $this->assertSame(7200, SessionPolicy::fromConfiguration($http)->idleTimeout);
        $this->assertSame(86400, SessionPolicy::fromConfiguration($http)->absoluteTimeout);
    }
}
