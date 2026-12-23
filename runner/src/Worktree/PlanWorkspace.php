<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Worktree;

use LlmDispatch\Runner\Support\ProcessExecutor;

/**
 * The planner stage of a pipeline run (v8): the planner may write one file,
 * the plan. collect() takes the plan out of the worktree and undoes every
 * other change the planner made, so the executor starts from the same tree as
 * a solo run and the diff limit counts only the executor's work.
 */
final class PlanWorkspace
{
    public const PLAN_FILE = 'IMPLEMENTATION_PLAN.md';
    private const PROJECT_DIR = 'mock-project';

    public function __construct(private readonly ProcessExecutor $executor) {}

    /**
     * @return array<string, string> path relative to the worktree => porcelain status
     */
    public function snapshot(string $worktreePath): array
    {
        $out = $this->executor->exec($worktreePath, ['git', 'status', '--porcelain=v1', '-uall', '-z'])->stdout;
        $entries = [];
        foreach (explode("\0", $out) as $entry) {
            if (strlen($entry) > 3) {
                $entries[substr($entry, 3)] = substr($entry, 0, 2);
            }
        }
        return $entries;
    }

    /**
     * @param array<string, string> $before snapshot taken before the planner ran
     */
    public function collect(string $worktreePath, array $before): PlanResult
    {
        $planPath = $worktreePath . '/' . self::PROJECT_DIR . '/' . self::PLAN_FILE;
        $planText = is_file($planPath) ? (string) file_get_contents($planPath) : null;
        if ($planText !== null) {
            unlink($planPath);
        }

        $strayPaths = [];
        $strayLines = 0;
        foreach ($this->snapshot($worktreePath) as $path => $status) {
            if (($before[$path] ?? null) === $status) {
                continue;
            }
            $strayPaths[] = $path;
            if ($status === '??') {
                $strayLines += substr_count((string) file_get_contents($worktreePath . '/' . $path), "\n");
                unlink($worktreePath . '/' . $path);
                continue;
            }
            $numstat = $this->executor->exec($worktreePath, ['git', 'diff', '--numstat', 'HEAD', '--', $path])->stdout;
            $parts = explode("\t", trim($numstat));
            $strayLines += (int) ($parts[0] ?? 0) + (int) ($parts[1] ?? 0);
            $this->executor->exec($worktreePath, ['git', 'checkout', 'HEAD', '--', $path]);
        }
        sort($strayPaths);

        return new PlanResult($planText, $strayPaths, $strayLines);
    }
}
