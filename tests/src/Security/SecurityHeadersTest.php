<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Security;

use PHPCensor\Security\SecurityHeaders;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @internal
 */
class SecurityHeadersTest extends TestCase
{
    public function testAddsBaselineHeaders(): void
    {
        $response = new Response();

        SecurityHeaders::apply($response, Request::create('http://ci.example/'));

        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        $this->assertSame(SecurityHeaders::CONTENT_SECURITY_POLICY, $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("frame-ancestors 'none'", (string) $response->headers->get('Content-Security-Policy'));
    }

    public function testOmitsHstsOverHttp(): void
    {
        $response = new Response();

        SecurityHeaders::apply($response, Request::create('http://ci.example/'));

        $this->assertFalse($response->headers->has('Strict-Transport-Security'));
    }

    public function testAddsHstsOverHttps(): void
    {
        $response = new Response();

        SecurityHeaders::apply($response, Request::create('https://ci.example/'));

        $this->assertSame(SecurityHeaders::STRICT_TRANSPORT_SECURITY, $response->headers->get('Strict-Transport-Security'));
    }

    public function testAddsHstsBehindProxy(): void
    {
        $request = Request::create('http://ci.example/');
        $request->headers->set('X-Forwarded-Proto', 'https');
        $response = new Response();

        SecurityHeaders::apply($response, $request);

        $this->assertTrue($response->headers->has('Strict-Transport-Security'));
    }

    public function testIgnoresForwardedHttp(): void
    {
        $request = Request::create('http://ci.example/');
        $request->headers->set('X-Forwarded-Proto', 'http');
        $response = new Response();

        SecurityHeaders::apply($response, $request);

        $this->assertFalse($response->headers->has('Strict-Transport-Security'));
    }

    public function testKeepsHeadersSetByProxy(): void
    {
        $response = new Response();
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Content-Security-Policy', "default-src 'none'");

        SecurityHeaders::apply($response, Request::create('https://ci.example/'));

        $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
        $this->assertSame("default-src 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertCount(1, $response->headers->all('X-Frame-Options'));
    }

    public function testIsIdempotent(): void
    {
        $response = new Response();
        $request = Request::create('https://ci.example/');

        SecurityHeaders::apply($response, $request);
        SecurityHeaders::apply($response, $request);

        $this->assertCount(1, $response->headers->all('Content-Security-Policy'));
        $this->assertCount(1, $response->headers->all('Strict-Transport-Security'));
    }
}
