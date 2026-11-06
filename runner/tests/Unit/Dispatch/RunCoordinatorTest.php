<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Dispatch;

use LlmDispatch\Runner\Dispatch\ModelCli;
use LlmDispatch\Runner\Dispatch\ModelResponse;
use LlmDispatch\Runner\Dispatch\DispatchEnvelopeBuilder;
use LlmDispatch\Runner\Dispatch\FailedChecksSummarizer;
use LlmDispatch\Runner\Dispatch\RateLimitInfo;
use LlmDispatch\Runner\Dispatch\RateLimitWaiter;
use LlmDispatch\Runner\Dispatch\RunCoordinator;
use LlmDispatch\Runner\Evaluator\CheckResult;
use LlmDispatch\Runner\Evaluator\EvaluationResult;
use LlmDispatch\Runner\Evaluator\Evaluator;
use LlmDispatch\Runner\Evaluator\EvaluatorInterface;
use PHPUnit\Framework\TestCase;

final class RunCoordinatorTest extends TestCase
{
    private function stubResponse(bool $isError = false, string $model = 'claude-haiku-4-5-20251001'): ModelResponse
    {
        return new ModelResponse(
            isError: $isError,
            resultText: 'ok',
            modelIdReported: $model,
            inputTokens: 100,
            outputTokens: 50,
            durationMs: 10_000,
            stopReason: 'end_turn',
            costUsd: 0.01,
            rateLimit: new RateLimitInfo('allowed', null),
            rawStdout: '',
            rawStderr: '',
            exitCode: 0,
        );
    }

    private function blockedResponse(): ModelResponse
    {
        return new ModelResponse(
            isError: true,
            resultText: 'rate limited',
            modelIdReported: '',
            inputTokens: 0,
            outputTokens: 0,
            durationMs: 100,
            stopReason: 'error',
            costUsd: 0.0,
            rateLimit: new RateLimitInfo('blocked', 2_000_000_100),
            rawStdout: '',
            rawStderr: '',
            exitCode: 1,
        );
    }

    private function passingEval(): EvaluationResult
    {
        return new EvaluationResult([new CheckResult('phpunit', true, [])], 1.0);
    }

    private function failingEval(): EvaluationResult
    {
        return new EvaluationResult([new CheckResult('phpunit', false, ['error' => 'boom'])], 1.0);
    }

    private function makeEvaluator(EvaluationResult ...$results): EvaluatorInterface
    {
        return new class($results) implements EvaluatorInterface {
            private int $calls = 0;
            /** @param list<EvaluationResult> $results */
            public function __construct(private readonly array $results) {}
            public function evaluate(array $taskDef, string $worktreePath): EvaluationResult
            {
                $r = $this->results[$this->calls] ?? end($this->results);
                $this->calls++;
                return $r;
            }
        };
    }

    /**
     * @param list<ModelResponse> $responses
     */
    private function makeClaudeCli(array $responses): ModelCli
    {
        return new class($responses) implements ModelCli {
            private int $index = 0;
            /** @param list<ModelResponse> $responses */
            public function __construct(private readonly array $responses) {}
            public function dispatch(string $prompt, string $modelId, string $cwd, array $allowedTools, ?string $effort = null): ModelResponse
            {
                $r = $this->responses[$this->index] ?? end($this->responses);
                $this->index++;
                return $r;
            }
        };
    }

    /**
     * A ModelCli stub that records every cwd it receives.
     *
     * @param list<ModelResponse> $responses
     */
    private function makeCapturingClaudeCli(array $responses, ?string &$capturedCwd): ModelCli
    {
        return new class($responses, $capturedCwd) implements ModelCli {
            private int $index = 0;
            /** @param list<ModelResponse> $responses */
            public function __construct(private readonly array $responses, private ?string &$capturedCwd) {}
            public function dispatch(string $prompt, string $modelId, string $cwd, array $allowedTools, ?string $effort = null): ModelResponse
            {
                $this->capturedCwd ??= $cwd;
                $r = $this->responses[$this->index] ?? end($this->responses);
                $this->index++;
                return $r;
            }
        };
    }

    /**
     * An EvaluatorInterface stub that records every worktreePath it receives.
     *
     * @param list<EvaluationResult> $results
     */
    private function makeCapturingEvaluator(array $results, ?string &$capturedWorktreePath): EvaluatorInterface
    {
        return new class($results, $capturedWorktreePath) implements EvaluatorInterface {
            private int $calls = 0;
            /** @param list<EvaluationResult> $results */
            public function __construct(private readonly array $results, private ?string &$capturedWorktreePath) {}
            public function evaluate(array $taskDef, string $worktreePath): EvaluationResult
            {
                $this->capturedWorktreePath ??= $worktreePath;
                $r = $this->results[$this->calls] ?? end($this->results);
                $this->calls++;
                return $r;
            }
        };
    }

    private function makeCoordinator(ModelCli $cli, EvaluatorInterface $evaluator): RunCoordinator
    {
        return new RunCoordinator(
            cli: $cli,
            evaluator: $evaluator,
            envelopeBuilder: new DispatchEnvelopeBuilder(),
            failedChecksSummarizer: new FailedChecksSummarizer(),
            rateLimitWaiter: new RateLimitWaiter(bufferSeconds: 0),
            sleeper: fn(int $s) => null,
            now: fn() => 3_000_000_000,
        );
    }

    public function testFirstIterationPassesReturnsPassedOutcome(): void
    {
        $cli = $this->makeClaudeCli([$this->stubResponse()]);
        $eval = $this->makeEvaluator($this->passingEval());

        $outcome = $this->makeCoordinator($cli, $eval)->execute(
            rawPrompt: 'do it',
            taskDef: ['success_criteria' => []],
            worktreePath: '/tmp/wt',
            modelId: 'claude-haiku-4-5-20251001',
            allowedTools: ['Bash'],
            maxIterations: 3,
            maxWallClockS: 1800,
        );

        $this->assertSame('passed', $outcome->finalOutcome);
        $this->assertSame(1, $outcome->iterationsUsed());
    }

    public function testIterationOneFailsIterationTwoPasses(): void
    {
        $cli = $this->makeClaudeCli([$this->stubResponse(), $this->stubResponse()]);
        $eval = $this->makeEvaluator($this->failingEval(), $this->passingEval());

        $outcome = $this->makeCoordinator($cli, $eval)->execute(
            rawPrompt: 'do it',
            taskDef: ['success_criteria' => []],
            worktreePath: '/tmp/wt',
            modelId: 'm',
            allowedTools: ['Bash'],
            maxIterations: 3,
            maxWallClockS: 1800,
        );

        $this->assertSame('passed', $outcome->finalOutcome);
        $this->assertSame(2, $outcome->iterationsUsed());
        $this->assertStringContainsString('Previous attempt failed', $outcome->iterations[1]->promptUsed);
    }

    public function testEscalationChainDispatchesEachIterationToTheNextModel(): void
    {
        $dispatched = [];
        $cli = new class($dispatched) implements ModelCli {
            /** @param list<array{string, ?string}> $dispatched */
            public function __construct(private array &$dispatched) {}
            public function dispatch(string $prompt, string $modelId, string $cwd, array $allowedTools, ?string $effort = null): ModelResponse
            {
                $this->dispatched[] = [$modelId, $effort];
                return new ModelResponse(
                    isError: false, resultText: 'ok', modelIdReported: $modelId, inputTokens: 1, outputTokens: 1,
                    durationMs: 1_000, stopReason: 'end_turn', costUsd: 0.01, rateLimit: new RateLimitInfo('allowed', null),
                    rawStdout: '', rawStderr: '', exitCode: 0,
                );
            }
        };
        $eval = $this->makeEvaluator($this->failingEval(), $this->passingEval());

        $outcome = $this->makeCoordinator($cli, $eval)->execute(
            rawPrompt: 'do it',
            taskDef: ['success_criteria' => []],
            worktreePath: '/tmp/wt',
            modelId: 'claude-haiku-5-5',
            allowedTools: [],
            maxIterations: 1,
            maxWallClockS: 3600,
            effort: 'medium',
            chain: [
                ['model_id' => 'claude-haiku-5-5', 'effort' => 'medium'],
                ['model_id' => 'claude-sonnet-5-5', 'effort' => 'high'],
                ['model_id' => 'claude-opus-5-5', 'effort' => 'medium'],
            ],
        );

        $this->assertSame('passed', $outcome->finalOutcome);
        $this->assertCount(2, $outcome->iterations, 'stops at the first tier that passes');
        $this->assertSame([['claude-haiku-5-5', 'medium'], ['claude-sonnet-5-5', 'high']], $dispatched);
        $this->assertSame('claude-sonnet-5-5', $outcome->iterations[1]->modelIdReported);
    }

    public function testAllThreeIterationsFailReturnsFailed(): void
    {
        $cli = $this->makeClaudeCli([$this->stubResponse(), $this->stubResponse(), $this->stubResponse()]);
        $eval = $this->makeEvaluator($this->failingEval(), $this->failingEval(), $this->failingEval());

        $outcome = $this->makeCoordinator($cli, $eval)->execute(
            rawPrompt: 'do it',
            taskDef: ['success_criteria' => []],
            worktreePath: '/tmp/wt',
            modelId: 'm',
            allowedTools: ['Bash'],
            maxIterations: 3,
            maxWallClockS: 1800,
        );

        $this->assertSame('failed', $outcome->finalOutcome);
        $this->assertSame(3, $outcome->iterationsUsed());
        $this->assertNull($outcome->errorCategory);
    }

    public function testIsErrorAfterRateLimitRetriesReturnsError(): void
    {
        $isError = new ModelResponse(
            isError: true,
            resultText: 'something broke',
            modelIdReported: '',
            inputTokens: 0, outputTokens: 0, durationMs: 100,
            stopReason: 'error', costUsd: 0.0,
            rateLimit: new RateLimitInfo('allowed', null),
            rawStdout: '', rawStderr: '', exitCode: 1,
        );

        $cli = $this->makeClaudeCli([$isError]);
        $eval = $this->makeEvaluator($this->passingEval());

        $outcome = $this->makeCoordinator($cli, $eval)->execute(
            rawPrompt: 'do it',
            taskDef: ['success_criteria' => []],
            worktreePath: '/tmp/wt',
            modelId: 'm',
            allowedTools: ['Bash'],
            maxIterations: 3,
            maxWallClockS: 1800,
        );

        $this->assertSame('error', $outcome->finalOutcome);
        $this->assertSame('claude_cli_is_error', $outcome->errorCategory);
    }

    public function testRateLimitBlockedThenSuccessOnRetryWithinIteration(): void
    {
        $cli = $this->makeClaudeCli([$this->blockedResponse(), $this->stubResponse()]);
        $eval = $this->makeEvaluator($this->passingEval());

        $outcome = $this->makeCoordinator($cli, $eval)->execute(
            rawPrompt: 'do it',
            taskDef: ['success_criteria' => []],
            worktreePath: '/tmp/wt',
            modelId: 'm',
            allowedTools: ['Bash'],
            maxIterations: 3,
            maxWallClockS: 1800,
        );

        $this->assertSame('passed', $outcome->finalOutcome);
        $this->assertSame(1, $outcome->iterationsUsed());
    }

    public function testWallClockExceededMidIterationReturnsError(): void
    {
        $longRun = new ModelResponse(
            isError: false,
            resultText: 'ok',
            modelIdReported: 'm',
            inputTokens: 100, outputTokens: 50,
            durationMs: 2_000_000,
            stopReason: 'end_turn', costUsd: 0.01,
            rateLimit: new RateLimitInfo('allowed', null),
            rawStdout: '', rawStderr: '', exitCode: 0,
        );

        $cli = $this->makeClaudeCli([$longRun]);
        $eval = $this->makeEvaluator($this->failingEval());

        $outcome = $this->makeCoordinator($cli, $eval)->execute(
            rawPrompt: 'do it',
            taskDef: ['success_criteria' => []],
            worktreePath: '/tmp/wt',
            modelId: 'm',
            allowedTools: ['Bash'],
            maxIterations: 3,
            maxWallClockS: 1800,
        );

        $this->assertSame('error', $outcome->finalOutcome);
        $this->assertSame('wall_clock_exceeded', $outcome->errorCategory);
    }

    public function testMaxRateLimitRetriesExceededReturnsError(): void
    {
        $cli = $this->makeClaudeCli([
            $this->blockedResponse(), $this->blockedResponse(),
            $this->blockedResponse(), $this->blockedResponse(),
        ]);
        $eval = $this->makeEvaluator($this->passingEval());

        $outcome = $this->makeCoordinator($cli, $eval)->execute(
            rawPrompt: 'do it',
            taskDef: ['success_criteria' => []],
            worktreePath: '/tmp/wt',
            modelId: 'm',
            allowedTools: ['Bash'],
            maxIterations: 3,
            maxWallClockS: 1800,
        );

        $this->assertSame('error', $outcome->finalOutcome);
        $this->assertSame('claude_cli_is_error', $outcome->errorCategory);
    }

    /**
     * Regression: ModelCli must receive the INNER path (outer + /mock-project),
     * while Evaluator must receive the OUTER worktree path.
     * Previously RunNextCommand passed the inner path to execute(), causing Evaluator
     * checks to double-append /mock-project and crash.
     */
    public function testForwardsEffortToCli(): void
    {
        $cli = new class($this->stubResponse()) implements ModelCli {
            public ?string $capturedEffort = null;
            public function __construct(private readonly ModelResponse $r) {}
            public function dispatch(string $prompt, string $modelId, string $cwd, array $allowedTools, ?string $effort = null): ModelResponse
            {
                $this->capturedEffort = $effort;
                return $this->r;
            }
        };

        $this->makeCoordinator($cli, $this->makeEvaluator($this->passingEval()))->execute(
            rawPrompt: 'do it',
            taskDef: ['success_criteria' => []],
            worktreePath: '/tmp/wt',
            modelId: 'm',
            allowedTools: ['Bash'],
            maxIterations: 1,
            maxWallClockS: 1800,
            effort: 'high',
        );

        $this->assertSame('high', $cli->capturedEffort);
    }

    public function testCliReceivesInnerPathAndEvaluatorReceivesOuterPath(): void
    {
        $capturedCliCwd = null;
        $capturedEvalPath = null;

        $cli = $this->makeCapturingClaudeCli([$this->stubResponse()], $capturedCliCwd);
        $eval = $this->makeCapturingEvaluator([$this->passingEval()], $capturedEvalPath);

        $outerPath = '/tmp/wt-123';

        $this->makeCoordinator($cli, $eval)->execute(
            rawPrompt: 'do it',
            taskDef: ['success_criteria' => []],
            worktreePath: $outerPath,
            modelId: 'm',
            allowedTools: ['Bash'],
            maxIterations: 1,
            maxWallClockS: 1800,
        );

        // ModelCli gets the subagent's working directory (inner path).
        $this->assertSame($outerPath . '/mock-project', $capturedCliCwd, 'ModelCli must receive outer/mock-project as cwd');

        // Evaluator gets the outer worktree root (Checks append /mock-project themselves).
        $this->assertSame($outerPath, $capturedEvalPath, 'Evaluator must receive the outer worktree path, not inner');

        // Regression: double-append must not occur.
        $this->assertNotSame($outerPath . '/mock-project/mock-project', $capturedEvalPath, 'Double /mock-project append must not reach Evaluator');
    }

    private function providerCoordinator(ModelCli $providerCli): RunCoordinator
    {
        $claude = new class implements ModelCli {
            public function dispatch(string $prompt, string $modelId, string $cwd, array $allowedTools, ?string $effort = null): ModelResponse
            {
                throw new \LogicException('the Claude adapter must not serve a non-Claude tier');
            }
        };

        return new RunCoordinator(
            cli: $claude,
            evaluator: $this->makeEvaluator($this->passingEval()),
            envelopeBuilder: new DispatchEnvelopeBuilder(),
            failedChecksSummarizer: new FailedChecksSummarizer(),
            rateLimitWaiter: new RateLimitWaiter(bufferSeconds: 0),
            sleeper: fn(int $s) => null,
            now: fn() => 3_000_000_000,
            clisByProvider: ['ollama' => $providerCli],
        );
    }

    private function executeOn(RunCoordinator $coordinator, string $provider): \LlmDispatch\Runner\Dispatch\RunOutcome
    {
        return $coordinator->execute(
            rawPrompt: 'do it',
            taskDef: ['success_criteria' => []],
            worktreePath: '/tmp/wt',
            modelId: 'qwen:1b',
            allowedTools: [],
            maxIterations: 1,
            maxWallClockS: 1800,
            provider: $provider,
        );
    }

    public function testNamedProviderIsServedByItsOwnAdapter(): void
    {
        $coordinator = $this->providerCoordinator($this->makeClaudeCli([$this->stubResponse(model: 'qwen:1b')]));

        $this->assertSame('qwen:1b', $this->executeOn($coordinator, 'ollama')->iterations[0]->modelIdReported);
    }

    public function testProviderWithoutAnAdapterIsRefusedRatherThanSentToClaude(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/no adapter wired for provider "kimi"/i');

        $this->executeOn($this->providerCoordinator($this->makeClaudeCli([$this->stubResponse()])), 'kimi');
    }

    public function testIterationKeepsTheHarnessDetailsTheAdapterReported(): void
    {
        $response = new ModelResponse(
            isError: false,
            resultText: 'ok',
            modelIdReported: 'qwen:1b',
            inputTokens: 1,
            outputTokens: 1,
            durationMs: 1000,
            stopReason: 'end_turn',
            costUsd: 0.0,
            rateLimit: new RateLimitInfo('allowed', null),
            rawStdout: '',
            rawStderr: '',
            exitCode: 0,
            harness: ['name' => 'runner-tool-loop/1', 'steps' => 7],
        );

        $outcome = $this->executeOn($this->providerCoordinator($this->makeClaudeCli([$response])), 'ollama');

        $this->assertSame(['name' => 'runner-tool-loop/1', 'steps' => 7], $outcome->iterations[0]->harness);
    }
}
