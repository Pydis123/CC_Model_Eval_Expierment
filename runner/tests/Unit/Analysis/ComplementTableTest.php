<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Analysis;

use LlmDispatch\Runner\Analysis\ComplementTable;
use PHPUnit\Framework\TestCase;

final class ComplementTableTest extends TestCase
{
    /**
     * @param list<string> $missed
     * @param list<string> $credited
     * @return array<string, mixed>
     */
    private function row(string $tier, array $missed, array $credited = []): array
    {
        return [
            'model_tier' => $tier,
            'metrics' => ['missed_defect_ids' => $missed, 'judge_credited_defect_ids' => $credited],
        ];
    }

    public function testListsOnlyDefectsABaselineRunMissed(): void
    {
        $table = ComplementTable::build(
            [$this->row('sonnet', ['race']), $this->row('opus', [])],
            ['qwen' => [$this->row('qwen', ['idor'])]],
        );

        $this->assertSame(['race'], array_column($table, 'defect'));
    }

    public function testCountsHowManyBaselineRunsMissedEachDefect(): void
    {
        $table = ComplementTable::build(
            [$this->row('sonnet', ['race']), $this->row('opus', ['race']), $this->row('haiku', [])],
            [],
        );

        $this->assertSame([2, 3], [$table[0]['baseline_missed'], $table[0]['baseline_runs']]);
    }

    public function testCountsCandidateRunsThatFoundTheDefectPerTier(): void
    {
        $table = ComplementTable::build(
            [$this->row('sonnet', ['race'])],
            [
                'qwen' => [$this->row('qwen', []), $this->row('qwen', ['race']), $this->row('qwen', [])],
                'gemma' => [$this->row('gemma', ['race'])],
            ],
        );

        $this->assertSame(
            ['qwen' => ['found' => 2, 'runs' => 3], 'gemma' => ['found' => 0, 'runs' => 1]],
            $table[0]['candidates'],
        );
    }

    public function testDefectTheJudgeCreditedIsNotCountedAsMissed(): void
    {
        $table = ComplementTable::build(
            [$this->row('sonnet', ['race']), $this->row('opus', ['race'], credited: ['race'])],
            ['qwen' => [$this->row('qwen', ['race'], credited: ['race'])]],
        );

        $this->assertSame(
            [1, ['found' => 1, 'runs' => 1]],
            [$table[0]['baseline_missed'], $table[0]['candidates']['qwen']],
        );
    }

    public function testMostOftenMissedDefectComesFirst(): void
    {
        $table = ComplementTable::build(
            [$this->row('sonnet', ['b-rare', 'a-common']), $this->row('opus', ['a-common']), $this->row('haiku', ['c-rare'])],
            [],
        );

        $this->assertSame(['a-common', 'b-rare', 'c-rare'], array_column($table, 'defect'));
    }

    public function testMechanicalViewCountsAJudgeCreditedDefectAsMissed(): void
    {
        $table = ComplementTable::build(
            [$this->row('sonnet', ['race'], credited: ['race'])],
            ['qwen' => [$this->row('qwen', ['race'], credited: ['race'])]],
            judgeCreditCounts: false,
        );

        $this->assertSame(
            [1, ['found' => 0, 'runs' => 1]],
            [$table[0]['baseline_missed'], $table[0]['candidates']['qwen']],
        );
    }
}
