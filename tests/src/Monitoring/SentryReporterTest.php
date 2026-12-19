<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Monitoring;

use Override;
use PHPCensor\ArrayConfiguration;
use PHPCensor\Monitoring\SentryReporter;
use PHPUnit\Framework\TestCase;

use function putenv;

/**
 * @internal
 */
final class SentryReporterTest extends TestCase
{
    private const string DSN = 'https://key@o0.ingest.sentry.io/0';

    #[Override]
    protected function tearDown(): void
    {
        putenv('SENTRY_DSN');
    }

    public function testStaysOffWithoutDsn(): void
    {
        putenv('SENTRY_DSN');

        $this->assertFalse(SentryReporter::init(new ArrayConfiguration([]), '1.0.0'));
        $this->assertSame('', SentryReporter::dsn(new ArrayConfiguration([])));
    }

    public function testReadsDsnFromEnvironment(): void
    {
        putenv('SENTRY_DSN=' . self::DSN);

        $this->assertSame(self::DSN, SentryReporter::dsn(new ArrayConfiguration([])));
    }

    public function testReadsDsnFromConfiguration(): void
    {
        putenv('SENTRY_DSN');

        $this->assertSame(self::DSN, SentryReporter::dsn(new ArrayConfiguration(['php-censor.sentry.dsn' => self::DSN])));
    }

    public function testEnvironmentWinsOverConfiguration(): void
    {
        putenv('SENTRY_DSN=' . self::DSN);

        $this->assertSame(self::DSN, SentryReporter::dsn(new ArrayConfiguration(['php-censor.sentry.dsn' => 'https://other@o0.ingest.sentry.io/1'])));
    }
}
