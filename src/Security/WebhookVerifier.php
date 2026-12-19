<?php

declare(strict_types=1);

namespace PHPCensor\Security;

use Symfony\Component\HttpFoundation\Request;

use function bin2hex;
use function hash_equals;
use function hash_hmac;
use function is_string;
use function random_bytes;
use function str_starts_with;
use function strtolower;
use function substr;

final class WebhookVerifier
{
    public const string PROVIDER_GITHUB = 'github';
    public const string PROVIDER_GITLAB = 'gitlab';
    public const string PROVIDER_BITBUCKET = 'bitbucket';
    public const string PROVIDER_GOGS = 'gogs';

    public const string TOKEN_HEADER = 'X-Webhook-Token';
    public const string TOKEN_PARAMETER = 'token';

    public static function generateSecret(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function verify(string $provider, string $secret, Request $request): bool
    {
        if ('' === $secret) {
            return false;
        }

        return match ($provider) {
            self::PROVIDER_GITHUB => $this->verifyPrefixedHmac($request->headers->get('X-Hub-Signature-256'), $secret, $request),
            self::PROVIDER_BITBUCKET => $this->verifyPrefixedHmac($request->headers->get('X-Hub-Signature'), $secret, $request),
            self::PROVIDER_GITLAB => $this->verifyToken($request->headers->get('X-Gitlab-Token'), $secret),
            self::PROVIDER_GOGS => $this->verifyHmac(
                $request->headers->get('X-Gogs-Signature') ?? $request->headers->get('X-Gitea-Signature'),
                $secret,
                $request
            ),
            default => $this->verifyToken(
                $request->headers->get(self::TOKEN_HEADER) ?? ($request->query->all()[self::TOKEN_PARAMETER] ?? null),
                $secret
            ),
        };
    }

    private function verifyPrefixedHmac(?string $header, string $secret, Request $request): bool
    {
        if (null === $header || !str_starts_with(strtolower($header), 'sha256=')) {
            return false;
        }

        return $this->verifyHmac(substr($header, 7), $secret, $request);
    }

    private function verifyHmac(?string $signature, string $secret, Request $request): bool
    {
        if (null === $signature || '' === $signature) {
            return false;
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, strtolower($signature));
    }

    private function verifyToken(mixed $token, string $secret): bool
    {
        if (!is_string($token) || '' === $token) {
            return false;
        }

        return hash_equals($secret, $token);
    }
}
