<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Support;

use LlmDispatch\Runner\Support\ProcessExecutor;
use PHPUnit\Framework\TestCase;

final class ProcessExecutorTest extends TestCase
{
    public function testPassesCustomEnvironmentToChild(): void
    {
        $executor = new ProcessExecutor();

        $result = $executor->exec(
            __DIR__,
            ['/bin/sh', '-c', 'echo "$MARKER-$PATH"'],
            ['MARKER' => 'isolated', 'PATH' => '/usr/bin:/bin'],
        );

        $this->assertStringContainsString('isolated-/usr/bin:/bin', $result->stdout);
    }

    public function testNullEnvInheritsParent(): void
    {
        $executor = new ProcessExecutor();

        $result = $executor->exec(
            __DIR__,
            ['/bin/sh', '-c', 'echo $HOME'],
        );

        $this->assertNotEmpty(trim($result->stdout));
    }

    public function testTimedExecReturnsOutputAndExitCodeOfACommandThatFinishes(): void
    {
        $result = (new ProcessExecutor())->execWithTimeout(__DIR__, ['/bin/sh', '-c', 'echo out; echo err >&2; exit 3'], null, 10);

        $this->assertSame([3, "out\n", "err\n", false], [$result->exitCode, $result->stdout, $result->stderr, $result->timedOut]);
    }

    public function testTimedExecKillsACommandThatOutlivesTheTimeout(): void
    {
        $started = microtime(true);

        $result = (new ProcessExecutor())->execWithTimeout(__DIR__, ['/bin/sh', '-c', 'echo before; sleep 20; echo after'], null, 1);

        $this->assertSame(
            [true, "before\n", true],
            [$result->timedOut, $result->stdout, microtime(true) - $started < 5],
        );
    }

    public function testTimedExecDoesNotStallOnOutputLargerThanAPipeBuffer(): void
    {
        $result = (new ProcessExecutor())->execWithTimeout(__DIR__, ['/bin/sh', '-c', 'yes abcdefghi | head -c 300000'], null, 10);

        $this->assertSame(300000, strlen($result->stdout));
    }

    public function testTimedExecPassesTheGivenEnvironment(): void
    {
        $result = (new ProcessExecutor())->execWithTimeout(__DIR__, ['/bin/sh', '-c', 'echo "$ONLY_THIS"'], ['ONLY_THIS' => 'yes', 'PATH' => '/usr/bin:/bin'], 10);

        $this->assertSame("yes\n", $result->stdout);
    }
}
