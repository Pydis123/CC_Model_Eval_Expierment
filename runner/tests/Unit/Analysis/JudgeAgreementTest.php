<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Analysis;

use LlmDispatch\Runner\Analysis\JudgeAgreement;
use PHPUnit\Framework\TestCase;

final class JudgeAgreementTest extends TestCase
{
    public function testComparesJudgeDecidedFindingsByPositionAndReportsAgreementPerOriginalVerdict(): void
    {
        $original = [
            $this->row('r1', 't', 'haiku55', [
                ['file' => 'a.php', 'line' => 1, 'status' => 'matched'],
                ['file' => 'a.php', 'line' => 5, 'status' => 'judge:real_unseeded'],
                ['file' => 'b.php', 'line' => 9, 'status' => 'judge:real_unseeded'],
                ['file' => 'c.php', 'line' => 2, 'status' => 'judge:hallucination'],
                ['file' => 'd.php', 'line' => 3, 'status' => 'judge:duplicate'],
            ]),
        ];
        $second = [
            $this->row('r1', 't', 'haiku55', [
                ['file' => 'a.php', 'line' => 1, 'status' => 'matched'],
                ['file' => 'a.php', 'line' => 5, 'status' => 'judge:real_unseeded'],
                ['file' => 'b.php', 'line' => 9, 'status' => 'judge:hallucination'],
                ['file' => 'c.php', 'line' => 2, 'status' => 'judge:hallucination'],
                ['file' => 'd.php', 'line' => 3, 'status' => 'judge:real_unseeded'],
            ]),
        ];

        $report = (new JudgeAgreement())->compare($original, $second);

        $this->assertSame(4, $report['t']['compared'], 'mechanically matched findings are not judge verdicts and are skipped');
        $this->assertSame(['real_unseeded' => ['n' => 2, 'agree' => 1], 'hallucination' => ['n' => 1, 'agree' => 1], 'duplicate' => ['n' => 1, 'agree' => 0]], $report['t']['by_original']);
        $this->assertSame(['real_unseeded' => 1, 'hallucination' => 1], $report['t']['matrix']['real_unseeded']);
        $this->assertEqualsWithDelta(0.5, $report['t']['overall_agreement'], 0.001);
        $this->assertSame([], $report['t']['misaligned']);
    }

    public function testMisalignedFindingsAreCountedNotCompared(): void
    {
        $original = [$this->row('r1', 't', 'opus55', [['file' => 'a.php', 'line' => 1, 'status' => 'judge:real_unseeded']])];
        $second = [$this->row('r1', 't', 'opus55', [['file' => 'z.php', 'line' => 1, 'status' => 'judge:hallucination']])];

        $report = (new JudgeAgreement())->compare($original, $second);

        $this->assertSame(0, $report['t']['compared']);
        $this->assertSame(['r1'], $report['t']['misaligned']);
        $this->assertNull($report['t']['overall_agreement']);
    }

    public function testRunsMissingFromTheSecondFileAreListed(): void
    {
        $original = [$this->row('r1', 't', 'opus55', []), $this->row('r2', 't', 'opus55', [])];
        $report = (new JudgeAgreement())->compare($original, [$this->row('r1', 't', 'opus55', [])]);

        $this->assertSame(['r2'], $report['t']['missing_in_second']);
    }

    public function testRendersAMarkdownSummaryWithTheSeventyPercentRule(): void
    {
        $original = [$this->row('r1', 't', 'haiku55', [
            ['file' => 'a.php', 'line' => 5, 'status' => 'judge:real_unseeded'],
            ['file' => 'b.php', 'line' => 9, 'status' => 'judge:real_unseeded'],
            ['file' => 'c.php', 'line' => 9, 'status' => 'judge:real_unseeded'],
        ])];
        $second = [$this->row('r1', 't', 'haiku55', [
            ['file' => 'a.php', 'line' => 5, 'status' => 'judge:real_unseeded'],
            ['file' => 'b.php', 'line' => 9, 'status' => 'judge:hallucination'],
            ['file' => 'c.php', 'line' => 9, 'status' => 'judge:real_unseeded'],
        ])];

        $md = (new JudgeAgreement())->render((new JudgeAgreement())->compare($original, $second), 'claude-opus-4-8', 'claude-sonnet-5-5');

        $this->assertStringContainsString('| real_unseeded | 3 | 2 | 67 % |', $md);
        $this->assertStringContainsString('below the 70 % rule', $md);
    }

    /**
     * @param list<array<string, mixed>> $findings
     * @return array<string, mixed>
     */
    private function row(string $runId, string $task, string $tier, array $findings): array
    {
        return ['run_id' => $runId, 'task_id' => $task, 'model_tier' => $tier, 'metrics' => ['findings' => $findings]];
    }
}
