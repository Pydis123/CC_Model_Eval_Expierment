<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Dispatch;

use LlmDispatch\Runner\Evaluator\EvaluatorInterface;
use LlmDispatch\Runner\Worktree\PlanWorkspace;
use RuntimeException;

final class RunCoordinator
{
    private const MAX_RATE_LIMIT_RETRIES_PER_ITERATION = 3;

    /** The planner reads and writes its plan; it has no shell and cannot edit files. */
    public const PLANNER_TOOLS = ['Read', 'Glob', 'Grep', 'Write', 'Edit'];

    /**
     * @param callable(int): void $sleeper
     * @param callable(): int     $now
     * @param array<string, ModelCli> $clisByProvider adapters for non-Claude tiers, keyed by Config provider name;
     *        $cli serves every run that names no provider
     */
    public function __construct(
        private readonly ModelCli $cli,
        private readonly EvaluatorInterface $evaluator,
        private readonly DispatchEnvelopeBuilder $envelopeBuilder,
        private readonly FailedChecksSummarizer $failedChecksSummarizer,
        private readonly RateLimitWaiter $rateLimitWaiter,
        private $sleeper,
        private $now,
        private readonly array $clisByProvider = [],
        private readonly ?PlanWorkspace $planWorkspace = null,
    ) {}

    /**
     * The planner stage of a pipeline run (v8): one dispatch with the planner
     * tools, then the plan is taken out of the worktree and every other change
     * the planner made is undone and counted.
     */
    public function plan(string $prompt, string $worktreePath, string $modelId, ?string $effort = null): PlannerOutcome
    {
        if ($this->planWorkspace === null) {
            throw new RuntimeException('A pipeline run needs a PlanWorkspace');
        }
        $before = $this->planWorkspace->snapshot($worktreePath);
        [$response] = $this->dispatchWithRateLimitRetries($this->cli, $prompt, $modelId, $worktreePath . '/mock-project', self::PLANNER_TOOLS, $effort);
        $plan = $this->planWorkspace->collect($worktreePath, $before);

        $errorCategory = match (true) {
            $response === null, $response->isError => 'claude_cli_is_error',
            $plan->planText === null || trim($plan->planText) === '' => 'no_plan',
            default => null,
        };

        return new PlannerOutcome(
            modelIdReported: $response?->modelIdReported ?? '',
            costUsd: $response?->costUsd ?? 0.0,
            tokensIn: $response?->inputTokens ?? 0,
            tokensOut: $response?->outputTokens ?? 0,
            wallClockS: $response === null ? 0 : (int) round($response->durationSeconds()),
            resultText: $response?->resultText ?? '',
            transcript: $response?->rawStdout ?? '',
            planText: $plan->planText,
            strayPaths: $plan->strayPaths,
            strayLines: $plan->strayLines,
            errorCategory: $errorCategory,
        );
    }

    /**
     * @param array{success_criteria: list<array<string, mixed>>} $taskDef
     * @param list<string> $allowedTools
     * @param ?list<array{model_id: string, effort: ?string}> $chain escalation chain: iteration i runs on
     *        chain[i-1] instead of $modelId/$effort, and the iteration count is the chain length
     *        (cheapest-first escalation on evaluator failure, v5 P6)
     * @param ?string $provider adapter to dispatch through; null is the Claude CLI
     */
    public function execute(
        string $rawPrompt,
        array $taskDef,
        string $worktreePath,
        string $modelId,
        array $allowedTools,
        int $maxIterations,
        int $maxWallClockS,
        ?string $effort = null,
        ?array $chain = null,
        ?string $provider = null,
    ): RunOutcome {
        $cli = $provider === null
            ? $this->cli
            : $this->clisByProvider[$provider] ?? throw new RuntimeException(sprintf('No adapter wired for provider "%s"', $provider));
        $iterations = [];
        $priorFailed = null;
        $elapsedS = 0;

        $subagentCwd = $worktreePath . '/mock-project';
        if ($chain !== null && $chain !== []) {
            $maxIterations = count($chain);
        }

        for ($i = 1; $i <= $maxIterations; $i++) {
            $prompt = $this->envelopeBuilder->build($rawPrompt, $priorFailed);
            $iterationModelId = $chain[$i - 1]['model_id'] ?? $modelId;
            $iterationEffort = $chain === null ? $effort : ($chain[$i - 1]['effort'] ?? null);

            [$response, $rateLimitIterations] = $this->dispatchWithRateLimitRetries($cli, $prompt, $iterationModelId, $subagentCwd, $allowedTools, $iterationEffort);

            if ($response === null) {
                $iterations[] = new IterationOutcome(
                    index: $i,
                    promptUsed: $prompt,
                    tokensIn: 0,
                    tokensOut: 0,
                    wallClockS: 0,
                    modelIdReported: '',
                    costUsd: 0.0,
                    evaluation: null,
                    errorCategory: 'claude_cli_is_error',
                );
                return new RunOutcome($iterations, 'error', 'claude_cli_is_error');
            }

            if ($response->isError) {
                $iterations[] = new IterationOutcome(
                    index: $i,
                    promptUsed: $prompt,
                    tokensIn: $response->inputTokens,
                    tokensOut: $response->outputTokens,
                    wallClockS: (int) round($response->durationSeconds()),
                    modelIdReported: $response->modelIdReported,
                    costUsd: $response->costUsd,
                    evaluation: null,
                    errorCategory: 'claude_cli_is_error',
                    resultText: $response->resultText,
                    transcript: $response->rawStdout,
                    harness: $response->harness,
                );
                return new RunOutcome($iterations, 'error', 'claude_cli_is_error');
            }

            $iterationWallS = (int) round($response->durationSeconds());
            $elapsedS += $iterationWallS;
            if ($elapsedS > $maxWallClockS) {
                $iterations[] = new IterationOutcome(
                    index: $i,
                    promptUsed: $prompt,
                    tokensIn: $response->inputTokens,
                    tokensOut: $response->outputTokens,
                    wallClockS: $iterationWallS,
                    modelIdReported: $response->modelIdReported,
                    costUsd: $response->costUsd,
                    evaluation: null,
                    errorCategory: 'wall_clock_exceeded',
                    resultText: $response->resultText,
                    transcript: $response->rawStdout,
                    harness: $response->harness,
                );
                return new RunOutcome($iterations, 'error', 'wall_clock_exceeded');
            }

            $evaluation = $this->evaluator->evaluate($taskDef, $worktreePath);

            $iterations[] = new IterationOutcome(
                index: $i,
                promptUsed: $prompt,
                tokensIn: $response->inputTokens,
                tokensOut: $response->outputTokens,
                wallClockS: $iterationWallS,
                modelIdReported: $response->modelIdReported,
                costUsd: $response->costUsd,
                evaluation: $evaluation,
                errorCategory: null,
                resultText: $response->resultText,
                transcript: $response->rawStdout,
                harness: $response->harness,
            );

            if ($evaluation->outcome === 'passed') {
                return new RunOutcome($iterations, 'passed', null);
            }

            $priorFailed = $this->failedChecksSummarizer->summarize($evaluation);
        }

        return new RunOutcome($iterations, 'failed', null);
    }

    /**
     * @param list<string> $allowedTools
     * @return array{0: ?ModelResponse, 1: int}
     */
    private function dispatchWithRateLimitRetries(
        ModelCli $cli,
        string $prompt,
        string $modelId,
        string $worktreePath,
        array $allowedTools,
        ?string $effort,
    ): array {
        for ($attempt = 0; $attempt <= self::MAX_RATE_LIMIT_RETRIES_PER_ITERATION; $attempt++) {
            $response = $cli->dispatch($prompt, $modelId, $worktreePath, $allowedTools, $effort);

            if (!$response->rateLimit->isBlocked()) {
                return [$response, $attempt];
            }

            $sleepSeconds = $this->rateLimitWaiter->computeSleepSeconds(
                $response->rateLimit,
                ($this->now)(),
            );
            ($this->sleeper)($sleepSeconds);
        }

        return [null, self::MAX_RATE_LIMIT_RETRIES_PER_ITERATION];
    }
}
