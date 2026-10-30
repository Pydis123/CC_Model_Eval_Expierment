<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Support;

/**
 * Resolves the LLM_DISPATCH_*_PATH overrides against the repo root.
 *
 * The campaign wrapper exports them as repo-relative paths. Evaluator checks
 * that spawn a second `cli` process (QueryCountCheck) do so with the worktree
 * as cwd, where a relative path points at nothing; v5-regression crashed on
 * exactly that on 2026-10-29. Relative overrides are therefore anchored to
 * the repo root, never to the current working directory.
 */
final class RepoPath
{
    public static function resolve(string $repoRoot, string $path): string
    {
        if ($path === '' || str_starts_with($path, '/')) {
            return $path;
        }

        return rtrim($repoRoot, '/') . '/' . $path;
    }
}
