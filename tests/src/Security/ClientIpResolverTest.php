<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Security;

use PHPCensor\ArrayConfiguration;
use PHPCensor\Security\ClientIpResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * @internal
 */
class ClientIpResolverTest extends TestCase
{
    private function request(string $remote, ?string $forwarded = null): Request
    {
        $server = ['REMOTE_ADDR' => $remote];

        if (null !== $forwarded) {
            $server['HTTP_X_FORWARDED_FOR'] = $forwarded;
        }

        return new Request([], [], [], [], [], $server);
    }

    public function testForwardedForIsIgnoredWithoutTrustedProxies(): void
    {
        $resolver = new ClientIpResolver();

        $this->assertSame('203.0.113.5', $resolver->resolve($this->request('203.0.113.5', '198.51.100.1')));
    }

    public function testForwardedForIsIgnoredFromAnUntrustedPeer(): void
    {
        $resolver = new ClientIpResolver(['10.0.0.0/8']);

        $this->assertSame('203.0.113.5', $resolver->resolve($this->request('203.0.113.5', '198.51.100.1')));
    }

    public function testRightmostUntrustedHopFromATrustedProxy(): void
    {
        $resolver = new ClientIpResolver(['10.0.0.0/8']);

        $this->assertSame(
            '198.51.100.7',
            $resolver->resolve($this->request('10.0.0.2', '1.2.3.4, 198.51.100.7, 10.0.0.3'))
        );
    }

    public function testInvalidHopFallsBackToThePeer(): void
    {
        $resolver = new ClientIpResolver(['10.0.0.0/8']);

        $this->assertSame('10.0.0.2', $resolver->resolve($this->request('10.0.0.2', 'not-an-ip')));
        $this->assertSame('10.0.0.2', $resolver->resolve($this->request('10.0.0.2')));
    }

    public function testMissingPeer(): void
    {
        $this->assertSame('unknown', new ClientIpResolver()->resolve(new Request()));
    }

    public function testReadsTheConfiguration(): void
    {
        $resolver = ClientIpResolver::fromConfiguration(new ArrayConfiguration([
            'php-censor' => ['security' => ['trusted_proxies' => ['127.0.0.1']]],
        ]));

        $this->assertSame('198.51.100.7', $resolver->resolve($this->request('127.0.0.1', '198.51.100.7')));
    }
}
