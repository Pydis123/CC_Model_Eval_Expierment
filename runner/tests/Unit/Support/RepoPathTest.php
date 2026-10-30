<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Support;

use LlmDispatch\Runner\Support\RepoPath;
use PHPUnit\Framework\TestCase;

final class RepoPathTest extends TestCase
{
    public function testRelativeOverrideIsAnchoredToRepoRootNotCwd(): void
    {
        self::assertSame(
            '/repo/experiment_config-v5-regression.json',
            RepoPath::resolve('/repo', 'experiment_config-v5-regression.json'),
        );
    }

    public function testAbsoluteOverrideIsKept(): void
    {
        self::assertSame('/elsewhere/state.json', RepoPath::resolve('/repo', '/elsewhere/state.json'));
    }

    public function testTrailingSlashOnRootDoesNotDouble(): void
    {
        self::assertSame('/repo/results/x.jsonl', RepoPath::resolve('/repo/', 'results/x.jsonl'));
    }

    public function testEmptyStaysEmptySoCallerFallsBackToDefault(): void
    {
        self::assertSame('', RepoPath::resolve('/repo', ''));
    }
}
