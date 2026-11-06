<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Evaluator\Findings;

use InvalidArgumentException;
use LlmDispatch\Runner\Evaluator\Findings\EnsembleMembers;
use PHPUnit\Framework\TestCase;

final class EnsembleMembersTest extends TestCase
{
    public function testParsesTiersWithAnOptionalResultsFileEach(): void
    {
        $this->assertSame(
            [['tier' => 'sonnet55', 'file' => 'results/results-v5-hard.jsonl'], ['tier' => 'qwen38', 'file' => null]],
            EnsembleMembers::parse('sonnet55@results/results-v5-hard.jsonl,qwen38'),
        );
    }

    public function testTheSameTierTwiceIsAllowedForASameFamilyControl(): void
    {
        $this->assertSame(
            ['sonnet55', 'sonnet55'],
            array_column(EnsembleMembers::parse('sonnet55,sonnet55'), 'tier'),
        );
    }

    public function testASingleMemberIsNotAUnion(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('--members needs at least two tiers, got: sonnet55');

        EnsembleMembers::parse('sonnet55');
    }

    public function testCombinationsTakeOneRunFromEachMember(): void
    {
        $this->assertSame(
            [[0, 0], [0, 1], [0, 2], [1, 0], [1, 1], [1, 2]],
            EnsembleMembers::combinations([['tier' => 'a', 'runs' => 2], ['tier' => 'b', 'runs' => 3]]),
        );
    }

    public function testCombinationsOfTheSameTierNeverPairARunWithItselfOrRepeatAPair(): void
    {
        $this->assertSame(
            [[0, 1], [0, 2], [1, 2]],
            EnsembleMembers::combinations([['tier' => 'a', 'runs' => 3], ['tier' => 'a', 'runs' => 3]]),
        );
    }

    public function testAMemberWithoutRunsGivesNoCombinations(): void
    {
        $this->assertSame([], EnsembleMembers::combinations([['tier' => 'a', 'runs' => 2], ['tier' => 'b', 'runs' => 0]]));
    }
}
