<?php

declare(strict_types=1);

namespace PHPCensor\Logging;

use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Override;
use PHPCensor\Model\Build;
use PHPCensor\Model\Secret;
use PHPCensor\Store\BuildStore;
use PHPCensor\Store\SecretStore;

use function array_keys;
use function mb_strcut;
use function sprintf;
use function str_replace;
use function strlen;
use function time;
use function trim;

/**
 * Class BuildDBLogHandler writes the build log to the database.
 *
 * @author Dmitry Khomutov <poisoncorpsee@gmail.com>
 */
class BuildDBLogHandler extends AbstractProcessingHandler
{
    public const string TRUNCATED_MARKER = '[LOG TRUNCATED: the build log reached the limit of %d bytes, further output is discarded]';

    protected string $logValue;

    /**
     * @var int last flush timestamp
     */
    protected int $flushTimestamp = 0;

    /**
     * @var int flush delay, seconds
     */
    protected int $flushDelay = 1;

    protected bool $dirty = false;

    protected bool $truncated = false;

    public function __construct(
        private readonly SecretStore $secretStore,
        protected BuildStore $buildStore,
        protected Build $build,
        int|string|Level $level = Level::Info,
        bool $bubble = true,
        private readonly int $maxLogSize = 0,
    ) {
        parent::__construct($level, $bubble);

        // We want to add to any existing saved log information.
        $this->logValue = (string) $build->getLog();
    }

    #[Override]
    public function __destruct()
    {
        $this->close();
    }

    #[Override]
    public function close(): void
    {
        $this->flush();
    }

    public function flush(): void
    {
        if (!$this->dirty) {
            return;
        }

        $this->flushData();
    }

    /**
     * Flush buffered data.
     */
    protected function flushData(): void
    {
        $this->build->setLog($this->logValue);
        $this->buildStore->save($this->build);

        $this->flushTimestamp = time();
        $this->dirty = false;
    }

    private function sanitize(string $message): string
    {
        return str_replace([
            '\/',
            '//',
            $this->build->getBuildPath(),
            ROOT_DIR,
        ], [
            '/',
            '//',
            '<BUILD_PATH>/',
            '<PHP_CENSOR_PATH>/',
        ], $message);
    }

    private function sanitizeSecrets(string $message): string
    {
        $replace = [];
        $secrets = $this->secretStore->getAll();
        /** @var Secret $secret */
        foreach ($secrets['items'] as $secret) {
            $value = $secret->getValue();
            $name = '%' . sprintf('SECRET:%s', $secret->getName()) . '%';
            if (trim($value)) {
                $replace[$name] = $secret->getValue();
            }
        }

        return SecretMasker::mask(str_replace($replace, array_keys($replace), $message));
    }

    /**
     * Write a log entry to the build log.
     */
    #[Override]
    protected function write(LogRecord $record): void
    {
        if ($this->truncated) {
            return;
        }

        $this->logValue .= $this->sanitize(
            $this->sanitizeSecrets(
                $record->message
            )
        ) . \PHP_EOL;
        $this->dirty = true;

        if ($this->maxLogSize > 0 && strlen($this->logValue) > $this->maxLogSize) {
            $this->logValue = mb_strcut($this->logValue, 0, $this->maxLogSize) . \PHP_EOL . sprintf(self::TRUNCATED_MARKER, $this->maxLogSize) . \PHP_EOL;
            $this->truncated = true;
            $this->flushData();

            return;
        }

        if (
            $record->level->value >= Level::Error->value
            || $this->flushTimestamp <= (time() - $this->flushDelay)
        ) {
            $this->flushData();
        }
    }
}
