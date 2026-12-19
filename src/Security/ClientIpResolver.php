<?php

declare(strict_types=1);

namespace PHPCensor\Security;

use PHPCensor\Common\Application\ConfigurationInterface;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;

use function array_map;
use function array_reverse;
use function explode;
use function filter_var;
use function strval;
use function trim;

final readonly class ClientIpResolver
{
    /**
     * @param string[] $trustedProxies
     */
    public function __construct(private array $trustedProxies = [])
    {
    }

    public static function fromConfiguration(ConfigurationInterface $configuration): self
    {
        return new self(array_map(strval(...), (array) $configuration->get('php-censor.security.trusted_proxies', [])));
    }

    public function resolve(Request $request): string
    {
        $remote = (string) $request->server->get('REMOTE_ADDR', '');

        if ('' === $remote || [] === $this->trustedProxies || !IpUtils::checkIp($remote, $this->trustedProxies)) {
            return '' === $remote ? 'unknown' : $remote;
        }

        $forwarded = (string) $request->headers->get('X-Forwarded-For', '');
        $hops = array_reverse(array_map(trim(...), explode(',', $forwarded)));

        foreach ($hops as $hop) {
            if (false === filter_var($hop, \FILTER_VALIDATE_IP)) {
                break;
            }

            if (!IpUtils::checkIp($hop, $this->trustedProxies)) {
                return $hop;
            }
        }

        return $remote;
    }
}
