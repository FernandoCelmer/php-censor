<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Logging;

use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use PHPCensor\Logging\BuildDBLogHandler;
use PHPCensor\Model\Build;
use PHPCensor\Store\BuildStore;
use PHPCensor\Store\SecretStore;
use PHPUnit\Framework\TestCase;

use function end;
use function sprintf;

/**
 * @internal
 */
class BuildDBLogHandlerTest extends TestCase
{
    public function testErrorRecordFlushesImmediately(): void
    {
        $secretStore = $this->createStub(SecretStore::class);
        $secretStore->method('getAll')->willReturn(['items' => [], 'count' => 0]);

        $build = $this->createStub(Build::class);
        $build->method('getLog')->willReturn('');
        $build->method('getBuildPath')->willReturn('/tmp/build/');

        $savedLogs = [];
        $buildStore = $this->createMock(BuildStore::class);
        $buildStore
            ->expects($this->exactly(2))
            ->method('save')
            ->with($build)
            ->willReturn($build)
        ;

        $build->method('setLog')->willReturnCallback(static function (?string $log) use (&$savedLogs): bool {
            $savedLogs[] = $log;

            return true;
        });

        $handler = new BuildDBLogHandler($secretStore, $buildStore, $build, Level::Debug);

        $handler->handle(new LogRecord(
            datetime: new DateTimeImmutable(),
            channel: 'php-censor',
            level: Level::Info,
            message: 'RUNNING PLUGIN: php_loc',
        ));

        $handler->handle(new LogRecord(
            datetime: new DateTimeImmutable(),
            channel: 'php-censor',
            level: Level::Error,
            message: 'Exception: Could not find phploc/phploc.phar',
        ));

        $handler->close();

        $this->assertCount(2, $savedLogs);
        $this->assertStringContainsString('RUNNING PLUGIN: php_loc', (string) $savedLogs[1]);
        $this->assertStringContainsString('Exception: Could not find phploc/phploc.phar', (string) $savedLogs[1]);
    }

    public function testCloseFlushesBufferedRecordsOnce(): void
    {
        $secretStore = $this->createStub(SecretStore::class);
        $secretStore->method('getAll')->willReturn(['items' => [], 'count' => 0]);

        $savedLogs = [];
        $build = $this->createStub(Build::class);
        $build->method('getLog')->willReturn('');
        $build->method('getBuildPath')->willReturn('/tmp/build/');
        $build->method('setLog')->willReturnCallback(static function (?string $log) use (&$savedLogs): bool {
            $savedLogs[] = $log;

            return true;
        });

        $buildStore = $this->createMock(BuildStore::class);
        $buildStore
            ->expects($this->exactly(2))
            ->method('save')
            ->with($build)
            ->willReturn($build)
        ;

        $handler = new BuildDBLogHandler($secretStore, $buildStore, $build, Level::Debug);

        $handler->handle(new LogRecord(
            datetime: new DateTimeImmutable(),
            channel: 'php-censor',
            level: Level::Info,
            message: 'First line',
        ));

        $handler->handle(new LogRecord(
            datetime: new DateTimeImmutable(),
            channel: 'php-censor',
            level: Level::Info,
            message: 'Second line',
        ));

        $handler->close();
        $handler->close();
        unset($handler);

        $this->assertCount(2, $savedLogs);
        $this->assertSame("First line\nSecond line\n", $savedLogs[1]);
    }

    private function record(string $message): LogRecord
    {
        return new LogRecord(
            datetime: new DateTimeImmutable(),
            channel: 'php-censor',
            level: Level::Info,
            message: $message,
        );
    }

    public function testLogIsTruncatedWithAVisibleMarker(): void
    {
        $secretStore = $this->createStub(SecretStore::class);
        $secretStore->method('getAll')->willReturn(['items' => [], 'count' => 0]);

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

        $handler = new BuildDBLogHandler($secretStore, $buildStore, $build, Level::Debug, true, 20);
        $handler->handle($this->record('0123456789'));
        $handler->handle($this->record('abcdefghijklmnopqrstuvwxyz'));
        $handler->handle($this->record('never stored'));
        $handler->close();

        $log = (string) end($savedLogs);

        $this->assertStringStartsWith("0123456789\nabcdefghi\n", $log);
        $this->assertStringContainsString(sprintf(BuildDBLogHandler::TRUNCATED_MARKER, 20), $log);
        $this->assertStringNotContainsString('never stored', $log);
    }

    public function testLogInsideTheLimitIsUnchanged(): void
    {
        $secretStore = $this->createStub(SecretStore::class);
        $secretStore->method('getAll')->willReturn(['items' => [], 'count' => 0]);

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

        $handler = new BuildDBLogHandler($secretStore, $buildStore, $build, Level::Debug, true, 1024);
        $handler->handle($this->record('First line'));
        $handler->close();

        $this->assertSame("First line\n", end($savedLogs));
    }
}
