<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Security;

use Override;
use PHPCensor\Security\WebhookVerifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

use function bin2hex;
use function hash_hmac;
use function random_bytes;
use function sha1;
use function str_replace;
use function strlen;
use function strtoupper;
use function substr;

/**
 * @internal
 */
class WebhookVerifierTest extends TestCase
{
    private const string BODY = '{"ref":"refs/heads/main"}';

    private string $secret;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->secret = bin2hex(random_bytes(16));
    }

    private function request(array $headers = [], array $query = [], string $body = self::BODY): Request
    {
        $server = [];

        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return new Request($query, [], [], [], [], $server, $body);
    }

    private function proof(string $kind, ?string $secret = null, string $body = self::BODY): string
    {
        $secret ??= $this->secret;

        return match ($kind) {
            'prefixed' => 'sha256=' . hash_hmac('sha256', $body, $secret),
            'hmac' => hash_hmac('sha256', $body, $secret),
            default => $secret,
        };
    }

    #[DataProvider('validProvider')]
    public function testValidSignatureIsAccepted(string $provider, string $header, string $kind): void
    {
        $request = $this->request([$header => $this->proof($kind)]);

        $this->assertTrue(new WebhookVerifier()->verify($provider, $this->secret, $request));
    }

    #[DataProvider('validProvider')]
    public function testWrongSecretIsRefused(string $provider, string $header, string $kind): void
    {
        $request = $this->request([$header => $this->proof($kind, bin2hex(random_bytes(16)))]);

        $this->assertFalse(new WebhookVerifier()->verify($provider, $this->secret, $request));
    }

    #[DataProvider('validProvider')]
    public function testMissingSignatureIsRefused(string $provider, string $header, string $kind): void
    {
        $verifier = new WebhookVerifier();

        $this->assertFalse($verifier->verify($provider, $this->secret, $this->request()));
        $this->assertFalse($verifier->verify($provider, $this->secret, $this->request([$header => ''])));
        $this->assertTrue($verifier->verify($provider, $this->secret, $this->request([$header => $this->proof($kind)])));
    }

    #[DataProvider('validProvider')]
    public function testEmptySecretRefusesEverything(string $provider, string $header, string $kind): void
    {
        $request = $this->request([$header => $this->proof($kind, '')]);

        $this->assertFalse(new WebhookVerifier()->verify($provider, '', $request));
    }

    public static function validProvider(): iterable
    {
        yield 'github' => ['github', 'X-Hub-Signature-256', 'prefixed'];
        yield 'bitbucket' => ['bitbucket', 'X-Hub-Signature', 'prefixed'];
        yield 'gitlab' => ['gitlab', 'X-Gitlab-Token', 'token'];
        yield 'gogs' => ['gogs', 'X-Gogs-Signature', 'hmac'];
        yield 'gitea' => ['gogs', 'X-Gitea-Signature', 'hmac'];
        yield 'git' => ['git', 'X-Webhook-Token', 'token'];
        yield 'hg' => ['hg', 'X-Webhook-Token', 'token'];
        yield 'svn' => ['svn', 'X-Webhook-Token', 'token'];
    }

    public function testSignatureHeaderOfAnotherProviderIsIgnored(): void
    {
        $verifier = new WebhookVerifier();

        $this->assertFalse($verifier->verify('gitlab', $this->secret, $this->request(['X-Hub-Signature-256' => $this->proof('prefixed')])));
        $this->assertFalse($verifier->verify('github', $this->secret, $this->request(['X-Hub-Signature' => 'sha1=' . sha1(self::BODY)])));
        $this->assertFalse($verifier->verify('github', $this->secret, $this->request(['X-Hub-Signature-256' => $this->proof('hmac')])));
        $this->assertFalse($verifier->verify('git', $this->secret, $this->request(['X-Gitlab-Token' => $this->secret])));
    }

    public function testTokenPrefixIsRefused(): void
    {
        $request = $this->request(['X-Webhook-Token' => substr($this->secret, 0, 8)]);

        $this->assertFalse(new WebhookVerifier()->verify('git', $this->secret, $request));
    }

    public function testTamperedBodyIsRefused(): void
    {
        $request = $this->request(['X-Hub-Signature-256' => $this->proof('prefixed')], [], '{"ref":"refs/heads/evil"}');

        $this->assertFalse(new WebhookVerifier()->verify('github', $this->secret, $request));
    }

    public function testUppercaseHexSignatureIsAccepted(): void
    {
        $request = $this->request(['X-Hub-Signature-256' => strtoupper($this->proof('prefixed'))]);

        $this->assertTrue(new WebhookVerifier()->verify('github', $this->secret, $request));
    }

    public function testGenericTokenInTheQuery(): void
    {
        $verifier = new WebhookVerifier();

        $this->assertTrue($verifier->verify('git', $this->secret, $this->request([], ['token' => $this->secret])));
        $this->assertFalse($verifier->verify('git', $this->secret, $this->request([], ['token' => 'nope'])));
        $this->assertFalse($verifier->verify('git', $this->secret, $this->request([], ['token' => ['x']])));
    }

    public function testGeneratedSecretsAreLongAndUnique(): void
    {
        $first = WebhookVerifier::generateSecret();

        $this->assertSame(64, strlen($first));
        $this->assertNotSame($first, WebhookVerifier::generateSecret());
    }
}
