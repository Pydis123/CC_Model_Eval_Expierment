<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Worktree;

final class PlanResult
{
    /**
     * @param ?string $planText the plan the planner wrote; null when it wrote none
     * @param list<string> $strayPaths files the planner changed besides the plan, now discarded
     */
    public function __construct(
        public readonly ?string $planText,
        public readonly array $strayPaths,
        public readonly int $strayLines,
    ) {}
}
