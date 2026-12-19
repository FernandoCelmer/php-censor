<?php

declare(strict_types=1);

namespace PHPCensor\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function explode;
use function strtolower;
use function trim;

final class SecurityHeaders
{
    public const string CONTENT_SECURITY_POLICY = "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; img-src 'self' data: https://www.gravatar.com; font-src 'self' data: https://fonts.gstatic.com; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";

    public const string STRICT_TRANSPORT_SECURITY = 'max-age=31536000';

    public static function apply(Response $response, Request $request): void
    {
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Content-Security-Policy' => self::CONTENT_SECURITY_POLICY,
        ];

        if (self::isHttps($request)) {
            $headers['Strict-Transport-Security'] = self::STRICT_TRANSPORT_SECURITY;
        }

        foreach ($headers as $name => $value) {
            if (!$response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }
    }

    private static function isHttps(Request $request): bool
    {
        if ($request->isSecure()) {
            return true;
        }

        $forwarded = explode(',', (string) $request->headers->get('X-Forwarded-Proto', ''));

        return 'https' === strtolower(trim($forwarded[0]));
    }
}
