<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Dispatch;

/**
 * The planner stage of a pipeline run (v8). errorCategory is null when a plan
 * was written; 'no_plan' when the planner finished without one.
 */
final class PlannerOutcome
{
    /**
     * @param list<string> $strayPaths files the planner changed besides the plan, discarded
     */
    public function __construct(
        public readonly string $modelIdReported,
        public readonly float $costUsd,
        public readonly int $tokensIn,
        public readonly int $tokensOut,
        public readonly int $wallClockS,
        public readonly string $resultText,
        public readonly string $transcript,
        public readonly ?string $planText,
        public readonly array $strayPaths,
        public readonly int $strayLines,
        public readonly ?string $errorCategory,
    ) {}
}
