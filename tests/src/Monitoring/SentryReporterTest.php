<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Monitoring;

use Override;
use PHPCensor\ArrayConfiguration;
use PHPCensor\Monitoring\SentryReporter;
use PHPUnit\Framework\TestCase;
use Sentry\Event;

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

    public function testBeforeSendRemovesSensitiveRequestFields(): void
    {
        $options = SentryReporter::options(new ArrayConfiguration([]), self::DSN, '1.0.0');
        $event = Event::createEvent();
        $event->setRequest([
            'url' => 'https://ci.example.com/webhook/github/1?secret=abc',
            'method' => 'POST',
            'query_string' => 'secret=abc',
            'data' => ['password' => 'p4ss'],
            'cookies' => ['PHPSESSID' => 'session'],
            'headers' => ['Authorization' => 'Bearer token', 'Cookie' => 'PHPSESSID=session'],
            'env' => ['DB_PASSWORD' => 'db-pass'],
        ]);

        $scrubbed = $options['before_send']($event);
        $request = $scrubbed->getRequest();

        $this->assertSame(['url' => 'https://ci.example.com/webhook/github/1', 'method' => 'POST'], $request);
        $this->assertFalse($options['send_default_pii']);
    }
}
