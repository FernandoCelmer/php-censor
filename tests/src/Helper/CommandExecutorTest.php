<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Helper;

use Exception;
use Override;
use PHPCensor\Exception\BuildTimeoutException;
use PHPCensor\Helper\CommandExecutor;
use PHPCensor\Logging\BuildLogger;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;

use function exec;
use function file_get_contents;
use function sprintf;
use function str_starts_with;
use function sys_get_temp_dir;
use function time;
use function trim;
use function uniqid;
use function unlink;
use function usleep;

/**
 * @internal
 */
class CommandExecutorTest extends TestCase
{
    use ProphecyTrait;

    protected CommandExecutor $testedExecutor;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $buildLogger = $this->prophesize(BuildLogger::class);

        $class = CommandExecutor::class;
        $this->testedExecutor = new $class($buildLogger->reveal(), __DIR__);
    }

    public function testGetLastOutputReturnsOutputOfCommand(): void
    {
        $this->testedExecutor->executeCommand(['echo "%s"', 'Hello World']);
        $output = $this->testedExecutor->getLastOutput();

        $this->assertSame('Hello World', $output);
    }

    public function testGetLastOutputForgetsPreviousCommandOutput(): void
    {
        $this->testedExecutor->executeCommand(['echo "%s"', 'Hello World']);
        $this->testedExecutor->executeCommand(['echo "%s"', 'Hello Tester']);
        $output = $this->testedExecutor->getLastOutput();

        $this->assertSame('Hello Tester', $output);
    }

    public function testExecuteCommandReturnsTrueForValidCommands(): void
    {
        $returnValue = $this->testedExecutor->executeCommand(['echo "%s"', 'Hello World']);

        $this->assertTrue($returnValue);
    }

    public function testExecuteCommandReturnsFalseForInvalidCommands(): void
    {
        $returnValue = $this->testedExecutor->executeCommand(['eerfdcvcho "%s" > /dev/null 2>&1', 'Hello World']);

        $this->assertFalse($returnValue);
    }

    public function testFindBinaryThrowsWhenNotFound(): void
    {
        self::expectException(Exception::class);

        $thisFileName = 'WorldWidePeace';
        $this->testedExecutor->findBinary($thisFileName);
    }

    public function testReplaceIllegalCharacters(): void
    {
        $this->assertSame(
            'start � end',
            $this->testedExecutor->replaceIllegalCharacters(
                "start \xf0\x9c\x83\x96 end"
            )
        );

        $this->assertSame(
            'start � end',
            $this->testedExecutor->replaceIllegalCharacters(
                "start \xF0\x9C\x83\x96 end"
            )
        );

        $this->assertSame(
            'start 123_X08�_X00�_Xa4�_5432 end',
            $this->testedExecutor->replaceIllegalCharacters(
                "start 123_X08\x08_X00\x00_Xa4\xa4_5432 end"
            )
        );
    }

    public function testCommandInsideTheDeadlineRunsNormally(): void
    {
        $this->testedExecutor->setDeadline(time() + 60, 60);

        $this->assertTrue($this->testedExecutor->executeCommand(['echo "%s"', 'inside']));
        $this->assertSame('inside', $this->testedExecutor->getLastOutput());
    }

    public function testDeadlineKillsTheProcessTree(): void
    {
        $pidFile = sys_get_temp_dir() . '/deadline-' . uniqid() . '.pid';
        $this->testedExecutor->setDeadline(time() + 1, 1);
        $started = time();

        try {
            $this->testedExecutor->executeCommand(['sh -c "sleep 47 & echo \$! > %s; wait"', $pidFile]);
            $this->fail('The command should have been stopped.');
        } catch (BuildTimeoutException $exception) {
            $this->assertSame('Build exceeded the maximum duration of 1 seconds and was stopped.', $exception->getMessage());
        }

        $this->assertLessThan(10, time() - $started);

        $pid = (int) file_get_contents($pidFile);
        unlink($pidFile);

        $this->assertGreaterThan(0, $pid);
        $this->assertFalse($this->isAlive($pid));
    }

    private function isAlive(int $pid): bool
    {
        for ($attempt = 0; $attempt < 30; ++$attempt) {
            $status = 0;
            $output = [];
            exec(sprintf('ps -o stat= -p %d', $pid), $output, $status);

            if (0 !== $status || [] === $output || str_starts_with(trim($output[0]), 'Z')) {
                return false;
            }

            usleep(100000);
        }

        return true;
    }

    public function testExpiredDeadlineRefusesNewCommands(): void
    {
        $this->testedExecutor->setDeadline(time() - 1, 5);

        $this->expectException(BuildTimeoutException::class);

        $this->testedExecutor->executeCommand(['echo "%s"', 'late']);
    }
}
