<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Cli\Command;

use DateTimeImmutable;
use DateTimeZone;
use LlmDispatch\Runner\Cli\CommandInterface;
use LlmDispatch\Runner\Execution\ConnectivityChecker;
use LlmDispatch\Runner\Execution\ConsecutiveErrorCounter;
use LlmDispatch\Runner\Execution\CrashContext;
use LlmDispatch\Runner\Execution\CrashDumper;
use LlmDispatch\Runner\Execution\OfflineGate;
use LlmDispatch\Runner\Execution\ProgressLogger;
use LlmDispatch\Runner\Execution\ResultsTailReader;
use LlmDispatch\Runner\Execution\SwapDetector;
use LlmDispatch\Runner\State\StateManager;

final class RunAllCommand implements CommandInterface
{
    private const MAX_REQUEUES_PER_RUN = 3;

    /** @var array<string, int> */
    private array $requeueCounts = [];

    /**
     * @param array<string, string> $environment
     * @param array<string, string|null> $pinnedModels config pins; the state's pins take precedence
     */
    public function __construct(
        private readonly CommandInterface $runNext,
        private readonly ProgressLogger $progressLogger,
        private readonly ConsecutiveErrorCounter $errorCounter,
        private readonly CrashDumper $crashDumper,
        private readonly StateManager $stateManager,
        private readonly array $environment,
        private readonly SwapDetector $swapDetector,
        private readonly ResultsTailReader $resultsTail,
        private readonly array $pinnedModels,
        private readonly string $pauseSentinelPath,
        private readonly OfflineGate $offlineGate,
        private readonly ConnectivityChecker $connectivity,
    ) {}

    public function run(array $args): int
    {
        $maxRuns = $this->argInt($args, '--max-runs=', PHP_INT_MAX);
        $runsExecuted = 0;

        while ($runsExecuted < $maxRuns) {
            if ($this->pauseSentinelPath !== '' && file_exists($this->pauseSentinelPath)) {
                $this->progressLogger->log('PAUSE sentinel found; stopping cleanly before next run.');
                return 0;
            }

            if (!$this->connectivity->isOnline()) {
                $this->progressLogger->log('offline before dispatch; gating until connectivity returns.');
                if (!$this->offlineGate->waitUntilOnline()) {
                    return 0; // PAUSE appeared while waiting
                }
            }

            $exit = $this->runNext->run([]);

            if ($exit === 1) {
                // Queue empty.
                $this->progressLogger->log('queue empty; done.');
                return 0;
            }

            if ($exit === 0) {
                // Registered run (passed or failed as normal outcome).
                $this->errorCounter->recordRegisteredRun();
                $this->checkForSwap();
                if ($this->swapDetector->shouldHalt()) {
                    $this->abortSwap();
                    return 11;
                }
                $runsExecuted++;
                continue;
            }

            if ($exit === 3) {
                $row = $this->resultsTail->last();
                $runId = (string) ($row['run_id'] ?? '');
                $errorCategory = (string) ($row['error_category'] ?? '');

                $requeues = $this->requeueCounts[$runId] ?? 0;
                if ($runId !== '' && $errorCategory === 'claude_cli_is_error' && $requeues < self::MAX_REQUEUES_PER_RUN) {
                    $this->requeueCounts[$runId] = $requeues + 1;
                    $this->stateManager->save($this->stateManager->load()->requeueCompleted($runId));
                    $this->progressLogger->log(sprintf(
                        'infra error (%s); run %s re-queued (%d/%d).',
                        $errorCategory,
                        $runId,
                        $this->requeueCounts[$runId],
                        self::MAX_REQUEUES_PER_RUN,
                    ));
                    if (!$this->connectivity->isOnline() && !$this->offlineGate->waitUntilOnline()) {
                        return 0; // PAUSE appeared while gating
                    }
                    continue; // breaker untouched, runsExecuted not incremented
                }

                // fall through: existing unexpected-error counter + abort logic unchanged
                $this->errorCounter->recordUnexpectedError();
                $this->progressLogger->log(
                    sprintf('unexpected error (count=%d/%d)', $this->errorCounter->count(), 5),
                );

                if ($this->errorCounter->shouldAbort()) {
                    $this->abort();
                    return 10;
                }

                $runsExecuted++;
                continue;
            }

            // Unknown non-zero exit from run-next — treat as unexpected error.
            $this->errorCounter->recordUnexpectedError();
            if ($this->errorCounter->shouldAbort()) {
                $this->abort();
                return 10;
            }
            $runsExecuted++;
        }

        return 0;
    }

    private function abort(): void
    {
        $state = $this->stateManager->load();
        $abortedAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');

        $context = new CrashContext(
            abortedAt: $abortedAt,
            reason: '5 consecutive unexpected errors',
            runsCompletedBeforeAbort: count($state->completedRuns),
            runsRemaining: count($state->remainingRuns),
            errors: [], // Detailed error capture is deferred to RunNextCommand's log; this is best-effort.
            stateSnapshot: $state,
            environment: $this->environment,
        );

        $path = $this->crashDumper->dump($context);

        $this->progressLogger->log(
            sprintf('ABORT after 5 consecutive unexpected errors. Crash dump: %s', $path),
        );
    }

    /**
     * @param list<string> $args
     */
    private function argInt(array $args, string $prefix, int $default): int
    {
        foreach ($args as $arg) {
            if (str_starts_with($arg, $prefix)) {
                return (int) substr($arg, strlen($prefix));
            }
        }
        return $default;
    }

    private function checkForSwap(): void
    {
        $row = $this->resultsTail->last();
        if ($row === null) {
            return;
        }
        // The campaign's pins live in state (pinned at init); the config's are usually null.
        $pins = array_merge(
            array_filter($this->pinnedModels, static fn($id) => $id !== null && $id !== ''),
            $this->stateManager->load()->pinnedModels ?? [],
        );
        $tier = (string) ($row['model_tier'] ?? '');
        if (isset($row['pipeline'], $row['planner']) && is_array($row['pipeline']) && is_array($row['planner'])) {
            // Pipeline row (v8): the planner and the executor are each checked against their own pin.
            $plannerTier = (string) ($row['pipeline']['planner'] ?? '');
            $plannerPin = (string) ($pins[$plannerTier] ?? '');
            if ($plannerPin !== '') {
                $this->swapDetector->record($plannerTier, (string) ($row['planner']['model_id_reported'] ?? ''), $plannerPin);
            }
            $tier = (string) ($row['pipeline']['executor'] ?? '');
        }
        $expected = (string) ($pins[$tier] ?? '');
        if ($tier === '' || $expected === '') {
            return;
        }
        $reported = '';
        foreach ((array) ($row['iterations'] ?? []) as $it) {
            $candidate = (string) ($it['model_id_reported'] ?? '');
            if ($candidate !== '') {
                $reported = $candidate;
            }
        }
        $this->swapDetector->record($tier, $reported, $expected);
    }

    private function abortSwap(): void
    {
        $reason = (string) $this->swapDetector->haltReason();
        $this->progressLogger->log('ABORT: ' . $reason);
        $state = $this->stateManager->load();
        $abortedAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        $context = new CrashContext(
            abortedAt: $abortedAt,
            reason: $reason,
            runsCompletedBeforeAbort: count($state->completedRuns),
            runsRemaining: count($state->remainingRuns),
            errors: [],
            stateSnapshot: $state,
            environment: $this->environment,
        );
        $this->crashDumper->dump($context);
    }
}
