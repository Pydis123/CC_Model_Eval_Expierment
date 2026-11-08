<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Analysis;

use LlmDispatch\Runner\Analysis\RejudgeOverlay;
use PHPUnit\Framework\TestCase;

final class RejudgeOverlayTest extends TestCase
{
    /** @return array<string, mixed> */
    private function row(string $runId, float $recall): array
    {
        return ['run_id' => $runId, 'metrics' => ['recall_judge_credited' => $recall, 'judge_prompt_version' => null]];
    }

    /** @return array<string, mixed> */
    private function rejudge(string $runId, int $version, float $recall): array
    {
        return ['run_id' => $runId, 'judge_prompt_version' => $version, 'metrics' => ['recall_judge_credited' => $recall]];
    }

    public function testReplacesTheMetricsOfARejudgedRunAndStampsTheVersion(): void
    {
        $rows = RejudgeOverlay::apply([$this->row('a', 0.5)], [$this->rejudge('a', 2, 0.9)]);

        $this->assertSame(['recall_judge_credited' => 0.9, 'judge_prompt_version' => 2], $rows[0]['metrics']);
    }

    public function testLeavesARunWithoutARejudgeUntouched(): void
    {
        $rows = RejudgeOverlay::apply([$this->row('a', 0.5), $this->row('b', 0.6)], [$this->rejudge('a', 2, 0.9)]);

        $this->assertSame(0.6, $rows[1]['metrics']['recall_judge_credited']);
    }

    public function testHighestPromptVersionWinsWhateverTheOrder(): void
    {
        $rows = RejudgeOverlay::apply(
            [$this->row('a', 0.5)],
            [$this->rejudge('a', 3, 0.7), $this->rejudge('a', 2, 0.9)],
        );

        $this->assertSame(0.7, $rows[0]['metrics']['recall_judge_credited']);
    }

    public function testIgnoresRejudgeRowsOfUnknownRunsAndRowsWithoutMetrics(): void
    {
        $rows = RejudgeOverlay::apply(
            [$this->row('a', 0.5)],
            [$this->rejudge('zzz', 2, 0.9), ['run_id' => 'a', 'judge_prompt_version' => 2]],
        );

        $this->assertSame(0.5, $rows[0]['metrics']['recall_judge_credited']);
    }
}
