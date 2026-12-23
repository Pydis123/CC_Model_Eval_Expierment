<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Worktree;

use LlmDispatch\Runner\Support\ProcessExecutor;
use LlmDispatch\Runner\Worktree\PlanWorkspace;
use PHPUnit\Framework\TestCase;

final class PlanWorkspaceTest extends TestCase
{
    private string $repo;

    protected function setUp(): void
    {
        $this->repo = sys_get_temp_dir() . '/plan-ws-' . bin2hex(random_bytes(4));
        mkdir($this->repo . '/mock-project/src', 0777, true);
        file_put_contents($this->repo . '/mock-project/src/A.php', "one\ntwo\n");
        file_put_contents($this->repo . '/top.txt', "x\n");
        $this->git(['init', '-q']);
        $this->git(['add', '.']);
        $this->git(['-c', 'user.email=t@t', '-c', 'user.name=t', 'commit', '-qm', 'init']);
        // Worktree preparation deletes tracked top-level entries; that is not the planner's change.
        unlink($this->repo . '/top.txt');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->repo));
    }

    public function testReturnsThePlanAndRemovesItsFile(): void
    {
        $ws = new PlanWorkspace(new ProcessExecutor());
        $before = $ws->snapshot($this->repo);
        file_put_contents($this->repo . '/mock-project/IMPLEMENTATION_PLAN.md', "# Plan\nstep\n");

        $result = $ws->collect($this->repo, $before);

        $this->assertSame("# Plan\nstep\n", $result->planText);
        $this->assertFileDoesNotExist($this->repo . '/mock-project/IMPLEMENTATION_PLAN.md');
        $this->assertSame([], $result->strayPaths);
    }

    public function testReturnsNullPlanWhenNoFileWasWritten(): void
    {
        $ws = new PlanWorkspace(new ProcessExecutor());

        $result = $ws->collect($this->repo, $ws->snapshot($this->repo));

        $this->assertNull($result->planText);
    }

    public function testDiscardsAndCountsEveryOtherChange(): void
    {
        $ws = new PlanWorkspace(new ProcessExecutor());
        $before = $ws->snapshot($this->repo);
        file_put_contents($this->repo . '/mock-project/IMPLEMENTATION_PLAN.md', "plan\n");
        file_put_contents($this->repo . '/mock-project/src/A.php', "one\nchanged\n");
        file_put_contents($this->repo . '/mock-project/src/New.php', "a\nb\nc\n");

        $result = $ws->collect($this->repo, $before);

        $this->assertSame(
            [['mock-project/src/A.php', 'mock-project/src/New.php'], 5, "one\ntwo\n", false],
            [$result->strayPaths, $result->strayLines, file_get_contents($this->repo . '/mock-project/src/A.php'), is_file($this->repo . '/mock-project/src/New.php')],
        );
    }

    public function testLeavesChangesThatPredateThePlannerAlone(): void
    {
        $ws = new PlanWorkspace(new ProcessExecutor());

        $result = $ws->collect($this->repo, $ws->snapshot($this->repo));

        $this->assertSame([[], false], [$result->strayPaths, is_file($this->repo . '/top.txt')]);
    }

    /** @param list<string> $args */
    private function git(array $args): void
    {
        (new ProcessExecutor())->exec($this->repo, ['git', ...$args]);
    }
}
