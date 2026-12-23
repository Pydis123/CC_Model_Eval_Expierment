<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Dispatch;

use LlmDispatch\Runner\Dispatch\DispatchEnvelopeBuilder;
use LlmDispatch\Runner\Dispatch\FailedChecksSummarizer;
use LlmDispatch\Runner\Dispatch\ModelCli;
use LlmDispatch\Runner\Dispatch\ModelResponse;
use LlmDispatch\Runner\Dispatch\RateLimitInfo;
use LlmDispatch\Runner\Dispatch\RateLimitWaiter;
use LlmDispatch\Runner\Dispatch\RunCoordinator;
use LlmDispatch\Runner\Evaluator\EvaluationResult;
use LlmDispatch\Runner\Evaluator\EvaluatorInterface;
use LlmDispatch\Runner\Support\ProcessExecutor;
use LlmDispatch\Runner\Worktree\PlanWorkspace;
use PHPUnit\Framework\TestCase;

final class RunCoordinatorPlanTest extends TestCase
{
    private string $repo;

    protected function setUp(): void
    {
        $this->repo = sys_get_temp_dir() . '/plan-coord-' . bin2hex(random_bytes(4));
        mkdir($this->repo . '/mock-project', 0777, true);
        file_put_contents($this->repo . '/mock-project/A.php', "a\n");
        $git = new ProcessExecutor();
        $git->exec($this->repo, ['git', 'init', '-q']);
        $git->exec($this->repo, ['git', 'add', '.']);
        $git->exec($this->repo, ['git', '-c', 'user.email=t@t', '-c', 'user.name=t', 'commit', '-qm', 'init']);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->repo));
    }

    public function testPlannerRunsInTheProjectWithPlannerToolsAndReturnsThePlan(): void
    {
        $cli = $this->cli(isError: false, writes: ['IMPLEMENTATION_PLAN.md' => "# Plan\n", 'A.php' => "b\n"]);

        $outcome = $this->coordinator($cli)->plan('ticket', $this->repo, 'claude-fable-5-2', 'high');

        $this->assertSame(
            [$this->repo . '/mock-project', RunCoordinator::PLANNER_TOOLS, 'claude-fable-5-2', 'high', "# Plan\n", ['mock-project/A.php'], null, 0.5],
            [$cli->cwd, $cli->tools, $cli->model, $cli->effort, $outcome->planText, $outcome->strayPaths, $outcome->errorCategory, $outcome->costUsd],
        );
    }

    public function testNoPlanFileIsANoPlanError(): void
    {
        $outcome = $this->coordinator($this->cli(isError: false, writes: []))->plan('ticket', $this->repo, 'm');

        $this->assertSame('no_plan', $outcome->errorCategory);
    }

    public function testACliErrorIsReportedAsSuch(): void
    {
        $outcome = $this->coordinator($this->cli(isError: true, writes: ['IMPLEMENTATION_PLAN.md' => "x\n"]))->plan('ticket', $this->repo, 'm');

        $this->assertSame('claude_cli_is_error', $outcome->errorCategory);
    }

    private function coordinator(ModelCli $cli): RunCoordinator
    {
        $evaluator = new class implements EvaluatorInterface {
            public function evaluate(array $taskDef, string $worktreePath): EvaluationResult
            {
                return new EvaluationResult([], 0.0);
            }
        };
        return new RunCoordinator(
            cli: $cli,
            evaluator: $evaluator,
            envelopeBuilder: new DispatchEnvelopeBuilder(),
            failedChecksSummarizer: new FailedChecksSummarizer(),
            rateLimitWaiter: new RateLimitWaiter(30),
            sleeper: static function (int $s): void {},
            now: static fn(): int => 0,
            planWorkspace: new PlanWorkspace(new ProcessExecutor()),
        );
    }

    /**
     * @param array<string, string> $writes files the fake planner writes into its cwd
     */
    private function cli(bool $isError, array $writes): ModelCli
    {
        return new class($isError, $writes) implements ModelCli {
            public ?string $cwd = null;
            /** @var list<string> */
            public array $tools = [];
            public ?string $model = null;
            public ?string $effort = null;

            /** @param array<string, string> $writes */
            public function __construct(private readonly bool $isError, private readonly array $writes) {}

            public function dispatch(string $prompt, string $modelId, string $cwd, array $allowedTools, ?string $effort = null): ModelResponse
            {
                [$this->cwd, $this->tools, $this->model, $this->effort] = [$cwd, $allowedTools, $modelId, $effort];
                foreach ($this->writes as $file => $content) {
                    file_put_contents($cwd . '/' . $file, $content);
                }
                return new ModelResponse(
                    isError: $this->isError,
                    resultText: 'Plan written.',
                    modelIdReported: $modelId,
                    inputTokens: 10,
                    outputTokens: 5,
                    durationMs: 2_000,
                    stopReason: 'end_turn',
                    costUsd: 0.5,
                    rateLimit: new RateLimitInfo('allowed', null),
                    rawStdout: '',
                    rawStderr: '',
                    exitCode: 0,
                );
            }
        };
    }
}
