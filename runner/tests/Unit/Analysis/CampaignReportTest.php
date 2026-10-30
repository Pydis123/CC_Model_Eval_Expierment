<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Analysis;

use LlmDispatch\Runner\Analysis\CampaignReport;
use PHPUnit\Framework\TestCase;

final class CampaignReportTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/campaign-report-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/results', 0o777, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testCellsTolerateVariableNAndCountReroutesOutsideThePassDenominator(): void
    {
        $this->writeResults('results/a.jsonl', [
            $this->row('r1', '103-code-review', 'haiku55', 'passed', ['recall' => 1.0, 'precision_adjusted' => 0.9, 'precision_mechanical' => 0.7, 'missed_defect_ids' => []]),
            $this->row('r2', '103-code-review', 'haiku55', 'failed', ['recall' => 0.6, 'precision_adjusted' => 0.9, 'precision_mechanical' => 0.7, 'missed_defect_ids' => ['d1', 'd2']]),
            $this->row('r3', '103-code-review', 'haiku55', 'passed', ['recall' => 0.9, 'precision_adjusted' => 0.9, 'precision_mechanical' => 0.7, 'missed_defect_ids' => ['d1']]),
            $this->row('r4', '103-code-review', 'opus55', 'passed', ['recall' => 1.0, 'precision_adjusted' => 1.0, 'precision_mechanical' => 1.0, 'missed_defect_ids' => []]),
            $this->row('r5', '103-code-review', 'opus55', 'passed', [], 'model_rerouted'),
        ]);
        $this->writeManifest(['c1' => ['kind' => 'capacity', 'results' => 'results/a.jsonl']]);

        $report = new CampaignReport($this->root);
        $cells = $report->cells($report->rows($report->campaigns()['c1']));

        $haiku = $cells['103-code-review']['haiku55'];
        $opus = $cells['103-code-review']['opus55'];
        $this->assertSame(3, $haiku->nScored);
        $this->assertSame(2, $haiku->nPassed);
        $this->assertSame(2, $haiku->nPassedAtRecall08, 'runs that passed and have recall ≥ 0.8: r1 and r3');
        $this->assertSame(1, $opus->nScored, 'rerouted run is not scored');
        $this->assertSame(1, $opus->nRerouted);
        $this->assertEqualsWithDelta(0.8333, $haiku->meanRecall, 0.001);
        $this->assertSame(['d1' => 2, 'd2' => 1], $haiku->missedCounts);
    }

    public function testRejudgeOverlayReplacesJudgeDependentMetricsAndOutcome(): void
    {
        $this->writeResults('results/a.jsonl', [
            $this->row('r1', '101-plan-review-notax', 'opus55', 'failed', ['recall' => 1.0, 'precision_adjusted' => 0.59, 'precision_mechanical' => 0.3, 'hallucinations' => 9, 'missed_defect_ids' => []]),
        ]);
        $this->writeResults('results/rejudge.jsonl', [
            ['run_id' => 'r1', 'task_id' => '101-plan-review-notax', 'judge_prompt_version' => 2, 'passed_rejudged' => true,
                'metrics' => ['recall' => 1.0, 'precision_adjusted' => 0.71, 'precision_mechanical' => 0.3, 'hallucinations' => 5, 'missed_defect_ids' => []]],
        ]);
        $this->writeManifest(['c1' => ['kind' => 'capacity', 'results' => 'results/a.jsonl', 'rejudge' => ['results/rejudge.jsonl']]]);

        $report = new CampaignReport($this->root);
        $cell = $report->cells($report->rows($report->campaigns()['c1']))['101-plan-review-notax']['opus55'];

        $this->assertSame(1, $cell->nPassed);
        $this->assertSame(1, $cell->nPassedFirstIteration, 'a one-iteration run that now passes also passes first-iteration');
        $this->assertEqualsWithDelta(0.71, $cell->meanPrecisionAdjusted, 0.001);
        $this->assertSame(5, $cell->hallucinations);
        $this->assertSame([2], $cell->judgePromptVersions);
    }

    public function testFirstIterationPassFallsBackToTheFirstIterationOutcome(): void
    {
        $old = $this->row('r1', '003-n-plus-one-fix', 'haiku55', 'passed', null);
        unset($old['passed_first_iteration']);
        $old['iterations'] = [
            ['index' => 1, 'evaluator_outcome' => 'failed', 'cost_usd' => 0.10, 'tokens_out' => 100],
            ['index' => 2, 'evaluator_outcome' => 'passed', 'cost_usd' => 0.15, 'tokens_out' => 120],
        ];
        $this->writeResults('results/a.jsonl', [$old]);
        $this->writeManifest(['c1' => ['kind' => 'capacity', 'results' => 'results/a.jsonl']]);

        $report = new CampaignReport($this->root);
        $cell = $report->cells($report->rows($report->campaigns()['c1']))['003-n-plus-one-fix']['haiku55'];

        $this->assertSame(1, $cell->nPassed);
        $this->assertSame(0, $cell->nPassedFirstIteration);
        $this->assertEqualsWithDelta(0.25, $cell->meanCostUsd, 0.0001, 'cost is the sum of the iterations');
    }

    /**
     * @param array<string, mixed>|null $metrics
     * @return array<string, mixed>
     */
    private function row(string $runId, string $task, string $tier, string $outcome, ?array $metrics, string $disposition = 'completed'): array
    {
        return [
            'run_id' => $runId, 'task_id' => $task, 'model_tier' => $tier, 'model_id' => 'm', 'n' => 1,
            'outcome' => $outcome, 'iterations_used' => 1, 'passed_first_iteration' => $outcome === 'passed',
            'iterations' => [['index' => 1, 'evaluator_outcome' => $outcome, 'cost_usd' => 0.5, 'tokens_out' => 1000, 'wall_clock_s' => 60]],
            'tokens_subagent_in' => 10, 'tokens_subagent_out' => 1000, 'wall_clock_subagent_s' => 60, 'wall_clock_total_s' => 70,
            'metrics' => $metrics, 'dispatch_disposition' => $disposition,
        ];
    }

    /** @param list<array<string, mixed>> $rows */
    private function writeResults(string $rel, array $rows): void
    {
        file_put_contents($this->root . '/' . $rel, implode('', array_map(static fn(array $r): string => json_encode($r) . "\n", $rows)));
    }

    /** @param array<string, array<string, mixed>> $campaigns */
    private function writeManifest(array $campaigns): void
    {
        file_put_contents($this->root . '/results/campaigns.json', json_encode(['campaigns' => $campaigns]));
    }
}
