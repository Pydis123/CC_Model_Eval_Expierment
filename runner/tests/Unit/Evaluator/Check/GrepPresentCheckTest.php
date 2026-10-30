<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Evaluator\Check;

use LlmDispatch\Runner\Evaluator\Check\GrepPresentCheck;
use LlmDispatch\Runner\Support\ProcessExecutor;
use LlmDispatch\Runner\Support\ProcessResult;
use PHPUnit\Framework\TestCase;

final class GrepPresentCheckTest extends TestCase
{
    public function testPassesWhenGrepFindsAtLeastOneMatch(): void
    {
        $stub = $this->stubExecutor(new ProcessResult(0, "REPORT.md:14:- closed_at does not exist\n", ''));
        $check = new GrepPresentCheck('closed_at', ['REPORT.md'], executor: $stub);

        $result = $check->run('/tmp/worktree');

        $this->assertTrue($result->passed);
        $this->assertSame('grep_present', $result->type);
        $this->assertCount(1, $result->details['matches']);
    }

    public function testFailsWhenGrepFindsNothing(): void
    {
        $stub = $this->stubExecutor(new ProcessResult(1, '', ''));
        $check = new GrepPresentCheck('closed_at', ['REPORT.md'], executor: $stub);

        $result = $check->run('/tmp/worktree');

        $this->assertFalse($result->passed);
        $this->assertSame([], $result->details['matches']);
    }

    public function testFailsWhenTheFileIsMissingAndSaysSo(): void
    {
        $stub = $this->stubExecutor(new ProcessResult(2, '', 'grep: REPORT.md: No such file or directory'));
        $check = new GrepPresentCheck('closed_at', ['REPORT.md'], executor: $stub);

        $result = $check->run('/tmp/worktree');

        $this->assertFalse($result->passed);
        $this->assertStringContainsString('No such file', $result->details['stderr']);
    }

    public function testCommandIsCaseInsensitiveExtendedGrep(): void
    {
        $captured = null;
        $stub = new class($captured) extends ProcessExecutor {
            public function __construct(public mixed &$captured) {}
            public function exec(string $cwd, array $command, ?array $env = null): ProcessResult
            {
                $this->captured = $command;
                return new ProcessResult(0, "x:1:y\n", '');
            }
        };
        $check = new GrepPresentCheck('PhpSpreadsheet|phpoffice', ['REPORT.md'], executor: $stub);

        $check->run('/tmp/worktree');

        $this->assertContains('-E', $captured);
        $this->assertContains('-i', $captured);
        $this->assertContains('PhpSpreadsheet|phpoffice', $captured);
    }

    private function stubExecutor(ProcessResult $result): ProcessExecutor
    {
        return new class($result) extends ProcessExecutor {
            public function __construct(private ProcessResult $stub) {}
            public function exec(string $cwd, array $command, ?array $env = null): ProcessResult
            {
                return $this->stub;
            }
        };
    }
}
