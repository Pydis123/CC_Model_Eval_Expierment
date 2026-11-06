<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Dispatch\Kimi;

use LlmDispatch\Runner\Dispatch\Kimi\KimiStreamParser;
use LlmDispatch\Runner\Dispatch\Kimi\ProcessKimiCli;
use LlmDispatch\Runner\Dispatch\ModelResponse;
use LlmDispatch\Runner\Dispatch\Sandbox\SeatbeltSandbox;
use LlmDispatch\Runner\Support\ProcessExecutor;
use LlmDispatch\Runner\Support\ProcessResult;
use PHPUnit\Framework\TestCase;

final class ProcessKimiCliTest extends TestCase
{
    private string $worktree;
    private float $now = 500.0;
    /** @var array{cwd?: string, command?: list<string>, env?: array<string, string>, timeout?: int} */
    private array $captured = [];

    protected function setUp(): void
    {
        $this->worktree = (string) realpath(sys_get_temp_dir()) . '/kimi_' . bin2hex(random_bytes(4));
        mkdir($this->worktree . '/mock-project', 0777, true);
    }

    protected function tearDown(): void
    {
        (new ProcessExecutor())->exec(sys_get_temp_dir(), ['rm', '-rf', $this->worktree]);
    }

    private function fixture(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/fixtures/kimi/with-model-and-usage.jsonl');
    }

    private function cli(ProcessResult $result, ?int $deadlineSeconds = null, float $runSeconds = 0.0): ProcessKimiCli
    {
        $executor = new class($result, $this->captured, $this->now, $runSeconds) extends ProcessExecutor {
            /** @param array<string, mixed> $captured */
            public function __construct(
                private readonly ProcessResult $result,
                private array &$captured,
                private float &$now,
                private readonly float $runSeconds,
            ) {}

            public function execWithTimeout(string $cwd, array $command, ?array $env, int $timeoutSeconds): ProcessResult
            {
                $this->captured = ['cwd' => $cwd, 'command' => $command, 'env' => $env, 'timeout' => $timeoutSeconds];
                $this->now += $this->runSeconds;
                return $this->result;
            }
        };

        return new ProcessKimiCli(
            executor: $executor,
            parser: new KimiStreamParser(),
            sandbox: new SeatbeltSandbox(deniedReadPaths: ['/home/someone'], allowedReadPaths: [], writablePaths: []),
            kimiBinary: '/opt/kimi/bin/kimi',
            cliVersion: '9.9.9',
            deadlineSeconds: $deadlineSeconds,
            clock: fn(): float => $this->now,
        );
    }

    private function dispatch(ProcessKimiCli $cli): ModelResponse
    {
        return $cli->dispatch('Review the project.', 'k3', $this->worktree . '/mock-project', []);
    }

    public function testRunsThePrintModeCommandInsideTheSandbox(): void
    {
        $this->dispatch($this->cli(new ProcessResult(0, $this->fixture(), '')));

        $this->assertSame(
            [SeatbeltSandbox::BINARY, '-p', '/opt/kimi/bin/kimi', '-p', 'Review the project.', '--output-format', 'stream-json', '-m', 'k3'],
            // Index 2 is the sandbox profile, checked on its own below.
            array_values(array_diff_key($this->captured['command'], [2 => true])),
        );
    }

    public function testSandboxMakesTheWholeRunExportWritableAndNothingElse(): void
    {
        $this->dispatch($this->cli(new ProcessResult(0, $this->fixture(), '')));

        $this->assertStringContainsString(
            '(allow file-write* (literal "/dev/null") (literal "/dev/tty") (subpath "' . $this->worktree . '"))',
            $this->captured['command'][2],
        );
    }

    public function testRunsInTheProjectDirectory(): void
    {
        $this->dispatch($this->cli(new ProcessResult(0, $this->fixture(), '')));

        $this->assertSame($this->worktree . '/mock-project', $this->captured['cwd']);
    }

    public function testOperatorSecretsInTheEnvironmentAreNotPassedOn(): void
    {
        putenv('KIMI_API_KEY=sk-leak');
        putenv('ANTHROPIC_API_KEY=sk-leak');
        putenv('AWS_SECRET_ACCESS_KEY=leak');
        try {
            $this->dispatch($this->cli(new ProcessResult(0, $this->fixture(), '')));
        } finally {
            putenv('KIMI_API_KEY');
            putenv('ANTHROPIC_API_KEY');
            putenv('AWS_SECRET_ACCESS_KEY');
        }

        $this->assertSame([], array_intersect(['KIMI_API_KEY', 'ANTHROPIC_API_KEY', 'AWS_SECRET_ACCESS_KEY'], array_keys($this->captured['env'])));
    }

    public function testEnvironmentKeepsWhatTheCliNeedsToRunAndLogIn(): void
    {
        putenv('KIMI_CODE_HOME=/home/someone/.kimi-review');
        try {
            $this->dispatch($this->cli(new ProcessResult(0, $this->fixture(), '')));
        } finally {
            putenv('KIMI_CODE_HOME');
        }

        $this->assertSame(
            [true, true, '/home/someone/.kimi-review'],
            [isset($this->captured['env']['PATH']), isset($this->captured['env']['HOME']), $this->captured['env']['KIMI_CODE_HOME']],
        );
    }

    public function testTemporaryFilesGoToAPrivateDirectoryInsideTheRunExport(): void
    {
        $this->dispatch($this->cli(new ProcessResult(0, $this->fixture(), '')));

        $this->assertSame(
            [$this->worktree . '/.tmp', true],
            [$this->captured['env']['TMPDIR'], is_dir($this->worktree . '/.tmp')],
        );
    }

    public function testProcessIsGivenTheDeadlineAsItsTimeout(): void
    {
        $this->dispatch($this->cli(new ProcessResult(0, $this->fixture(), ''), deadlineSeconds: 2400));

        $this->assertSame(2400, $this->captured['timeout']);
    }

    public function testResponseCarriesTheParsedStreamAndTheRunnersClock(): void
    {
        $response = $this->dispatch($this->cli(new ProcessResult(0, $this->fixture(), ''), runSeconds: 42.5));

        $this->assertSame(
            [false, 'Done: two findings.', 'k3', 2700, 100, 42_500, 0.0, 'end_turn'],
            [
                $response->isError, $response->resultText, $response->modelIdReported, $response->inputTokens,
                $response->outputTokens, $response->durationMs, $response->costUsd, $response->stopReason,
            ],
        );
    }

    public function testHarnessDetailsNameTheCliAndTheSandbox(): void
    {
        $harness = $this->dispatch($this->cli(new ProcessResult(0, $this->fixture(), '')))->harness;

        $this->assertSame(
            [
                'name' => 'kimi-code-cli',
                'version' => '9.9.9',
                'sandbox' => 'seatbelt',
                'tool_calls' => 1,
                'unparsed_lines' => 1,
                'exit_code' => 0,
                'stop' => 'end_turn',
                'deadline_hit' => false,
            ],
            $harness,
        );
    }

    public function testNonZeroExitIsAnError(): void
    {
        $response = $this->dispatch($this->cli(new ProcessResult(1, '', 'not logged in')));

        $this->assertSame([true, 'not logged in'], [$response->isError, $response->resultText]);
    }

    public function testStreamWithoutAnAssistantMessageIsAnError(): void
    {
        $response = $this->dispatch($this->cli(new ProcessResult(0, '', '')));

        $this->assertTrue($response->isError);
    }

    public function testTimedOutRunIsADeadlineStopNotAnError(): void
    {
        $response = $this->dispatch($this->cli(new ProcessResult(137, $this->fixture(), '', timedOut: true), deadlineSeconds: 60));

        $this->assertSame(
            [false, 'deadline', true],
            [$response->isError, $response->stopReason, $response->harness['deadline_hit']],
        );
    }

    public function testRetryableExitCodeIsReportedAsABlockedRateLimit(): void
    {
        $response = $this->dispatch($this->cli(new ProcessResult(75, '', 'quota exceeded')));

        $this->assertTrue($response->rateLimit->isBlocked());
    }

    public function testTranscriptIsKeptForLaterScanning(): void
    {
        $this->assertSame($this->fixture(), $this->dispatch($this->cli(new ProcessResult(0, $this->fixture(), '')))->rawStdout);
    }
}
