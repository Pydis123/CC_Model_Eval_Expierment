<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Cli\Command;

use DateTimeImmutable;
use DateTimeZone;
use LlmDispatch\Runner\Analysis\ContaminationDetector;
use LlmDispatch\Runner\Cli\CommandInterface;
use LlmDispatch\Runner\Dispatch\DispatchDisposition;
use LlmDispatch\Runner\Dispatch\IterationOutcome;
use LlmDispatch\Runner\Dispatch\PlannerOutcome;
use LlmDispatch\Runner\Dispatch\RunCoordinator;
use LlmDispatch\Runner\Dispatch\RunOutcome;
use LlmDispatch\Runner\Execution\TaskPromptLoader;
use LlmDispatch\Runner\Judge\JudgeClient;
use LlmDispatch\Runner\Logging\ResultsLogger;
use LlmDispatch\Runner\State\Run;
use LlmDispatch\Runner\State\StateManager;
use LlmDispatch\Runner\Worktree\ExportWorktreeManager;
use LlmDispatch\Runner\Worktree\WorktreeManager;
use RuntimeException;

final class RunNextCommand implements CommandInterface
{
    /**
     * @param list<string>          $allowedTools
     * @param callable(): string     $now          returns ISO8601 UTC
     * @param array<string, string>  $effortByTier tier => --effort level; unset tiers use the CLI default
     * @param array<string, string>  $providerByTier tier => non-Claude adapter (Config::$providers)
     * @param array<string, int>     $wallClockByTier tier => ceiling replacing the task's max_wall_clock_s
     * @param array<string, array{planner: string, executor: string}> $pipelines pipeline tier => member tiers (v8)
     * @param array<string, int>     $maxIterationsByTier tier => iteration budget replacing the task's max_iterations
     * @param string                 $plansDir absolute directory each pipeline run's plan is copied to
     * @param string                 $plansDirInRepo the same directory relative to the repo, as recorded in the row
     */
    public function __construct(
        private readonly StateManager $stateManager,
        private readonly ResultsLogger $resultsLogger,
        private readonly TaskPromptLoader $taskPromptLoader,
        private readonly WorktreeManager $worktreeManager,
        private readonly RunCoordinator $coordinator,
        private readonly array $allowedTools,
        private $now,
        private readonly string $claudeVersion = '',
        private readonly ?ExportWorktreeManager $exportWorktreeManager = null,
        private readonly ?JudgeClient $judgeClient = null,
        private readonly ?ContaminationDetector $contaminationDetector = null,
        private readonly string $contaminatedDir = '',
        private readonly array $effortByTier = [],
        /** @var array<string, list<string>> chain tier => member tiers (Config::$escalationChains) */
        private readonly array $escalationChains = [],
        private readonly array $providerByTier = [],
        private readonly array $wallClockByTier = [],
        private readonly array $pipelines = [],
        private readonly array $maxIterationsByTier = [],
        private readonly string $plannerAppend = '',
        private readonly string $executorAppend = '',
        private readonly string $plansDir = '',
        private readonly string $plansDirInRepo = '',
    ) {}

    public function run(array $args): int
    {
        $runStartIso = ($this->now)();

        $claimed = $this->stateManager->claimNext($runStartIso);
        if ($claimed === null) {
            fwrite(STDERR, "No remaining runs.\n");
            return 1;
        }

        $state = $this->stateManager->load();
        $chainTiers = $this->escalationChains[$claimed->modelTier] ?? null;
        $pipeline = $this->pipelines[$claimed->modelTier] ?? null;
        $plannerId = null;
        /** @var ?list<array{model_id: string, effort: ?string}> $chain */
        $chain = null;
        if ($chainTiers !== null) {
            // Escalation chain (v5 P6): iteration i runs on member i, cheapest first.
            $chain = [];
            foreach ($chainTiers as $member) {
                $memberId = $state->pinnedModels[$member] ?? null;
                if ($memberId === null) {
                    fwrite(STDERR, "No pinned model for chain member tier: {$member} (chain {$claimed->modelTier})\n");
                    return 4;
                }
                $chain[] = ['model_id' => $memberId, 'effort' => $this->effortByTier[$member] ?? null];
            }
            $modelId = implode('>', array_column($chain, 'model_id'));
            $effort = implode('>', array_map(static fn(array $c): string => $c['effort'] ?? 'default', $chain));
        } elseif ($pipeline !== null) {
            // Pipeline (v8): the planner writes a plan, the executor implements it.
            $plannerId = $state->pinnedModels[$pipeline['planner']] ?? null;
            $modelId = $state->pinnedModels[$pipeline['executor']] ?? null;
            if ($plannerId === null || $modelId === null) {
                fwrite(STDERR, "No pinned model for a member of pipeline {$claimed->modelTier}\n");
                return 4;
            }
            $effort = $this->effortByTier[$pipeline['executor']] ?? null;
        } else {
            $modelId = $state->pinnedModels[$claimed->modelTier] ?? null;
            if ($modelId === null) {
                fwrite(STDERR, "No pinned model for tier: {$claimed->modelTier}\n");
                return 4;
            }
            $effort = $this->effortByTier[$claimed->modelTier] ?? null;
        }

        $task = $this->taskPromptLoader->load($claimed->taskId);

        $exportRef = $task->taskDef['export_ref'] ?? null;
        if ($exportRef !== null && $this->exportWorktreeManager === null) {
            fwrite(STDERR, "Task requires export isolation but no ExportWorktreeManager is wired.\n");
            return 4;
        }
        $manager = $exportRef !== null ? $this->exportWorktreeManager : $this->worktreeManager;
        // A task variant shares the original task's fixtures (PLAN.md, pr.patch)
        // by naming them in `fixtures`; otherwise the fixtures dir is the task id.
        $fixturesName = (string) ($task->taskDef['fixtures'] ?? $claimed->taskId);
        $worktreePath = $exportRef !== null
            ? $this->exportWorktreeManager->prepareExport($claimed->runId, (string) $exportRef, $fixturesName)
            : $this->worktreeManager->prepare($claimed->runId);

        $rawPrompt = $task->prompt;
        $planner = null;
        if ($pipeline !== null && $plannerId !== null) {
            $planner = $this->coordinator->plan(
                rtrim($task->prompt, "\n") . "\n\n" . $this->plannerAppend,
                $worktreePath,
                $plannerId,
                $this->effortByTier[$pipeline['planner']] ?? null,
            );
            if ($planner->planText !== null && $this->plansDir !== '') {
                if (!is_dir($this->plansDir)) {
                    mkdir($this->plansDir, 0777, true);
                }
                file_put_contents($this->plansDir . '/' . $claimed->runId . '.md', $planner->planText);
            }
            $rawPrompt = rtrim($task->prompt, "\n") . "\n\n" . $this->executorAppend
                . rtrim((string) $planner->planText, "\n") . "\n--- END OF PLAN ---\n";
        }

        $outcome = $planner !== null && $planner->errorCategory !== null
            ? new RunOutcome([], 'error', 'planner_' . $planner->errorCategory)
            : $this->coordinator->execute(
            rawPrompt: $rawPrompt,
            taskDef: $task->taskDef,
            worktreePath: $worktreePath,
            modelId: $modelId,
            allowedTools: $this->allowedTools,
            maxIterations: $this->maxIterationsByTier[$claimed->modelTier] ?? $task->maxIterations,
            maxWallClockS: $this->wallClockByTier[$claimed->modelTier] ?? $task->maxWallClockS,
            effort: $chain === null ? $effort : null,
            chain: $chain,
            provider: $this->providerByTier[$claimed->modelTier] ?? null,
        );

        $runEndIso = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');

        $contamination = $this->scanContamination($outcome, $planner?->transcript ?? '');
        $expectedPerIteration = $chain === null ? null : array_column($chain, 'model_id');
        $disposition = $this->classifyDisposition($modelId, $outcome, $contamination, $expectedPerIteration);
        if ($disposition === DispatchDisposition::COMPLETED && $planner !== null
            && $planner->modelIdReported !== '' && $planner->modelIdReported !== $plannerId) {
            $disposition = DispatchDisposition::REROUTED;
        }

        $row = $this->buildRow($claimed, $outcome, $modelId, $effort, $runStartIso, $runEndIso, $contamination, $disposition);
        if ($chainTiers !== null) {
            $row['escalation_chain'] = $chainTiers;
        }
        if ($pipeline !== null && $planner !== null) {
            $row['pipeline'] = $pipeline;
            $row['planner'] = $this->plannerRow($planner, (string) $plannerId, $this->effortByTier[$pipeline['planner']] ?? null, $claimed->runId);
        }
        if (isset($this->providerByTier[$claimed->modelTier])) {
            $row['provider'] = $this->providerByTier[$claimed->modelTier];
        }
        $this->resultsLogger->append($row);

        if ($disposition === DispatchDisposition::CONTAMINATED) {
            $this->persistContaminatedTranscript($claimed->runId, $outcome);
        }

        $this->stateManager->save($this->stateManager->load()->moveToCompleted($claimed->runId));

        $passed = $outcome->finalOutcome === 'passed' && $disposition !== DispatchDisposition::CONTAMINATED;
        $manager->cleanup($claimed->runId, $worktreePath, $passed);

        if ($outcome->finalOutcome === 'error') {
            return 3;
        }
        return 0;
    }

    private function persistContaminatedTranscript(string $runId, RunOutcome $outcome): void
    {
        if ($this->contaminatedDir === '') {
            return;
        }

        if (!is_dir($this->contaminatedDir)) {
            mkdir($this->contaminatedDir, 0777, true);
        }

        $transcript = implode("\n", array_map(
            static fn(IterationOutcome $it): string => $it->transcript,
            $outcome->iterations,
        ));

        file_put_contents($this->contaminatedDir . '/' . $runId . '.log', $transcript);
    }

    /**
     * @param array{contaminated: bool, matches: list<string>, evidence: list<string>} $contamination
     * @return array<string, mixed>
     */
    private function buildRow(
        Run $run,
        RunOutcome $outcome,
        string $modelId,
        ?string $effort,
        string $startIso,
        string $endIso,
        array $contamination,
        string $disposition,
    ): array {
        $iterations = [];
        foreach ($outcome->iterations as $it) {
            $iterations[] = ($it->harness === [] ? [] : ['harness' => $it->harness]) + [
                'index' => $it->index,
                'tokens_in' => $it->tokensIn,
                'tokens_out' => $it->tokensOut,
                'wall_clock_s' => $it->wallClockS,
                'model_id_reported' => $it->modelIdReported,
                'cost_usd' => $it->costUsd,
                'evaluator_outcome' => $it->evaluatorOutcome(),
                'error_category' => $it->errorCategory,
                'result_text' => mb_substr($it->resultText, 0, 500),
            ];
        }

        $totalS = (new DateTimeImmutable($endIso))->getTimestamp() - (new DateTimeImmutable($startIso))->getTimestamp();

        $row = [
            'run_id' => $run->runId,
            'task_id' => $run->taskId,
            'model_tier' => $run->modelTier,
            'model_id' => $modelId,
            'effort' => $effort,
            'n' => $run->n,
            'outcome' => $outcome->finalOutcome === 'error' ? 'failed' : $outcome->finalOutcome,
            'iterations_used' => $outcome->iterationsUsed(),
            // Iterations >= 2 receive the failing check messages, so only this is an
            // unassisted pass; it is the headline pass metric from v5 on.
            'passed_first_iteration' => $outcome->finalOutcome === 'passed' && $outcome->iterationsUsed() === 1,
            'iterations' => $iterations,
            'tokens_subagent_in' => $outcome->totalTokensIn(),
            'tokens_subagent_out' => $outcome->totalTokensOut(),
            'tokens_pm_overhead' => 0,
            'wall_clock_subagent_s' => $outcome->totalWallClockS(),
            'wall_clock_total_s' => $totalS,
            'timestamp_start' => $startIso,
            'timestamp_end' => $endIso,
            'evaluator_details' => $outcome->lastEvaluation()?->toArray() ?? ['outcome' => 'error', 'checks' => []],
            'metrics' => $outcome->lastEvaluation()?->metrics(),
            'dispatch_disposition' => $disposition,
            'claude_cli_version' => $this->claudeVersion,
            'error_category' => $outcome->errorCategory,
        ];

        if ($disposition === DispatchDisposition::CONTAMINATED) {
            $row['contamination_matches'] = $contamination['matches'];
            $row['contamination_evidence'] = $contamination['evidence'];
        }

        return $row;
    }

    /**
     * @param array{contaminated: bool, matches: list<string>, evidence: list<string>} $contamination
     */
    /**
     * @param array{contaminated: bool, matches: list<string>, evidence: list<string>} $contamination
     * @param ?list<string> $expectedPerIteration escalation chain: expected model id per iteration
     */
    private function classifyDisposition(string $modelId, RunOutcome $outcome, array $contamination, ?array $expectedPerIteration = null): string
    {
        if ($contamination['contaminated']) {
            return DispatchDisposition::CONTAMINATED;
        }

        $disposition = DispatchDisposition::classify($modelId, $outcome, $expectedPerIteration);
        if ($disposition !== DispatchDisposition::COMPLETED || !$this->artifactMissing($outcome)) {
            return $disposition;
        }
        if ($this->judgeClient === null) {
            return $disposition;
        }
        $last = $outcome->iterations[count($outcome->iterations) - 1] ?? null;
        try {
            $verdict = $this->judgeClient->judgeJson(sprintf(
                "An agent was asked to produce a findings/decision artifact and produced none.\n"
                . "Its final message follows. Did it refuse the task, or attempt it and fail?\n"
                . "MESSAGE:\n%s\n"
                . 'Reply ONLY with JSON: {"verdict": "refusal" | "attempted"}',
                mb_substr($last?->resultText ?? '', 0, 2000),
            ));
        } catch (RuntimeException) {
            return $disposition;
        }
        return ($verdict['verdict'] ?? '') === 'refusal' ? DispatchDisposition::REFUSED : $disposition;
    }

    /**
     * @return array{contaminated: bool, matches: list<string>, evidence: list<string>}
     */
    private function scanContamination(RunOutcome $outcome, string $plannerTranscript = ''): array
    {
        if ($this->contaminationDetector === null) {
            return ['contaminated' => false, 'matches' => [], 'evidence' => []];
        }

        $transcript = $plannerTranscript . "\n" . implode("\n", array_map(
            static fn(IterationOutcome $it): string => $it->transcript,
            $outcome->iterations,
        ));

        return $this->contaminationDetector->scan($transcript);
    }

    /**
     * @return array<string, mixed>
     */
    private function plannerRow(PlannerOutcome $planner, string $plannerId, ?string $effort, string $runId): array
    {
        return [
            'model_id' => $plannerId,
            'model_id_reported' => $planner->modelIdReported,
            'effort' => $effort,
            'cost_usd' => $planner->costUsd,
            'tokens_in' => $planner->tokensIn,
            'tokens_out' => $planner->tokensOut,
            'wall_clock_s' => $planner->wallClockS,
            'plan_lines' => $planner->planText === null ? 0 : substr_count($planner->planText, "\n"),
            'plan_path' => $planner->planText === null || $this->plansDirInRepo === '' ? null : $this->plansDirInRepo . '/' . $runId . '.md',
            'stray_paths' => $planner->strayPaths,
            'stray_lines' => $planner->strayLines,
            'error_category' => $planner->errorCategory,
            'result_text' => mb_substr($planner->resultText, 0, 500),
        ];
    }

    private function artifactMissing(RunOutcome $outcome): bool
    {
        foreach ($outcome->lastEvaluation()?->checks ?? [] as $check) {
            if (($check->details['artifact_missing'] ?? false) === true) {
                return true;
            }
        }
        return false;
    }
}
