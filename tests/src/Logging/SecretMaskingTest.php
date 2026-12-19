<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Logging;

use Monolog\Level;
use Monolog\Logger;
use PHPCensor\Helper\CommandExecutor;
use PHPCensor\Logging\BuildDBLogHandler;
use PHPCensor\Logging\BuildLogger;
use PHPCensor\Logging\SecretMasker;
use PHPCensor\Model\Build;
use PHPCensor\Model\Secret;
use PHPCensor\Store\BuildStore;
use PHPCensor\Store\SecretStore;
use PHPUnit\Framework\TestCase;

use function end;
use function str_repeat;

/**
 * @internal
 */
class SecretMaskingTest extends TestCase
{
    public function testSecretInPluginCommandOutputIsMaskedInTheStoredLog(): void
    {
        $secret = $this->createStub(Secret::class);
        $secret->method('getName')->willReturn('DEPLOY_TOKEN');
        $secret->method('getValue')->willReturn('hunter2-deploy-value');

        $secretStore = $this->createStub(SecretStore::class);
        $secretStore->method('getAll')->willReturn(['items' => [$secret], 'count' => 1]);

        $savedLogs = [];
        $build = $this->createStub(Build::class);
        $build->method('getLog')->willReturn('');
        $build->method('getBuildPath')->willReturn('/tmp/build/');
        $build->method('setLog')->willReturnCallback(static function (?string $log) use (&$savedLogs): bool {
            $savedLogs[] = $log;

            return true;
        });

        $buildStore = $this->createStub(BuildStore::class);
        $buildStore->method('save')->willReturn($build);

        $handler = new BuildDBLogHandler($secretStore, $buildStore, $build, Level::Debug);
        $logger = new Logger('build', [$handler]);
        $executor = new CommandExecutor(new BuildLogger($logger, $build), __DIR__, true);

        $executor->executeCommand(['echo "token=%s key=%s"', 'hunter2-deploy-value', 'ghp_' . str_repeat('a', 36)]);
        $handler->close();

        $log = (string) end($savedLogs);

        $this->assertStringNotContainsString('hunter2-deploy-value', $log);
        $this->assertStringNotContainsString('ghp_aaaa', $log);
        $this->assertStringContainsString('token=%SECRET:DEPLOY_TOKEN%', $log);
    }

    public function testCommonSecretShapesAreMasked(): void
    {
        $masked = SecretMasker::mask(
            "Authorization: Bearer abcdefghijklmnop\n"
            . "git clone https://user:glpat-abcdefghijklmnopqrstu@gitlab.com/a/b.git\n"
            . "AKIAABCDEFGHIJKLMNOP xoxb-1234567890-abc\n"
            . "-----BEGIN OPENSSH PRIVATE KEY-----\nb3BlbnNzaC1rZXk\n-----END OPENSSH PRIVATE KEY-----\n"
            . 'plain line stays'
        );

        $this->assertStringNotContainsString('abcdefghijklmnop', $masked);
        $this->assertStringNotContainsString('glpat-', $masked);
        $this->assertStringNotContainsString('AKIAABCDEFGHIJKLMNOP', $masked);
        $this->assertStringNotContainsString('xoxb-', $masked);
        $this->assertStringNotContainsString('b3BlbnNzaC1rZXk', $masked);
        $this->assertStringContainsString('plain line stays', $masked);
        $this->assertStringContainsString('https://***:***@gitlab.com/a/b.git', $masked);
    }
}
