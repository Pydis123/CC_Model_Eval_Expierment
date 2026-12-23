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

    public function testHardRecallAndProvenanceAreAveragedWhenTheRowsCarryThem(): void
    {
        $this->writeResults('results/a.jsonl', [
            $this->row('r1', '102-x', 'haiku55', 'passed', ['recall' => 0.8, 'recall_hard' => 1.0, 'recall_by_provenance' => ['claude-seeded' => 0.9, 'oss-history' => 0.5], 'missed_defect_ids' => ['d1']]),
            $this->row('r2', '102-x', 'haiku55', 'passed', ['recall' => 0.6, 'recall_hard' => 0.5, 'recall_by_provenance' => ['claude-seeded' => 0.7], 'missed_defect_ids' => ['d1', 'd2']]),
            $this->row('r3', '103-code-review', 'haiku55', 'passed', ['recall' => 0.9, 'missed_defect_ids' => []]),
        ]);
        $this->writeManifest(['c1' => ['kind' => 'capacity', 'results' => 'results/a.jsonl']]);

        $report = new CampaignReport($this->root);
        $cells = $report->cells($report->rows($report->campaigns()['c1']));

        $hard = $cells['102-x']['haiku55'];
        $this->assertEqualsWithDelta(0.75, $hard->meanRecallHard, 0.001);
        $this->assertEqualsWithDelta(0.5, $hard->minRecallHard, 0.001);
        $this->assertEqualsWithDelta(0.8, $hard->recallByProvenance['claude-seeded'], 0.001);
        $this->assertEqualsWithDelta(0.5, $hard->recallByProvenance['oss-history'], 0.001, 'a provenance present in one row is averaged over that row only');
        $this->assertNull($cells['103-code-review']['haiku55']->meanRecallHard, 'untagged ground truth: no hard recall');
        $this->assertSame([], $cells['103-code-review']['haiku55']->recallByProvenance);
    }

    public function testEscalationChainRowsCountThePassingRungAndTheirCostIsTheWholeChain(): void
    {
        $chain = static function (string $id, array $iterations, string $outcome): array {
            return [
                'run_id' => $id, 'task_id' => '002-vague', 'model_tier' => 'escalate', 'model_id' => 'h>s>o', 'n' => 1,
                'outcome' => $outcome, 'iterations_used' => count($iterations), 'passed_first_iteration' => ($iterations[0]['evaluator_outcome'] ?? '') === 'passed',
                'iterations' => $iterations, 'escalation_chain' => ['haiku55', 'sonnet55', 'opus55'],
                'tokens_subagent_in' => 1, 'tokens_subagent_out' => 1, 'wall_clock_subagent_s' => 1, 'wall_clock_total_s' => 1,
                'metrics' => null, 'dispatch_disposition' => 'completed',
            ];
        };
        $it = static fn(string $model, string $outcome, float $cost): array => ['index' => 1, 'model_id_reported' => $model, 'evaluator_outcome' => $outcome, 'cost_usd' => $cost];
        $this->writeResults('results/a.jsonl', [
            $chain('r1', [$it('claude-haiku-5-5', 'passed', 0.05)], 'passed'),
            $chain('r2', [$it('claude-haiku-5-5', 'failed', 0.05), $it('claude-sonnet-5-5', 'passed', 0.30)], 'passed'),
            $chain('r3', [$it('claude-haiku-5-5', 'failed', 0.05), $it('claude-sonnet-5-5', 'failed', 0.30), $it('claude-opus-5-5', 'passed', 0.80)], 'passed'),
            $chain('r4', [$it('claude-haiku-5-5', 'failed', 0.05), $it('claude-sonnet-5-5', 'failed', 0.30), $it('claude-opus-5-5', 'failed', 0.80)], 'failed'),
        ]);
        $this->writeManifest(['c1' => ['kind' => 'capacity', 'results' => 'results/a.jsonl']]);

        $report = new CampaignReport($this->root);
        $cell = $report->cells($report->rows($report->campaigns()['c1']))['002-vague']['escalate'];

        $this->assertSame(['haiku55', 'sonnet55', 'opus55'], $cell->escalationChain);
        $this->assertSame(['haiku55' => 1, 'sonnet55' => 1, 'opus55' => 1, 'none' => 1], $cell->passedAtRung);
        $this->assertEqualsWithDelta((0.05 + 0.35 + 1.15 + 1.15) / 4, $cell->meanCostUsd, 0.0001);
        $this->assertNull($report->cells($report->rows($report->campaigns()['c1']))['002-vague']['escalate']->meanRecallHard);
    }

    public function testWriterRendersHardRecallAndRungBreakdown(): void
    {
        $this->writeResults('results/a.jsonl', [
            $this->row('r1', '102-x', 'haiku55', 'passed', ['recall' => 0.8, 'recall_hard' => 1.0, 'recall_by_provenance' => ['oss-history' => 0.8], 'precision_adjusted' => 0.9, 'precision_mechanical' => 0.5, 'missed_defect_ids' => ['d1'], 'true_positives' => 4]),
            $this->row('r2', '102-x', 'haiku55', 'passed', ['recall' => 0.6, 'recall_hard' => 0.5, 'recall_by_provenance' => ['oss-history' => 0.6], 'precision_adjusted' => 0.9, 'precision_mechanical' => 0.5, 'missed_defect_ids' => ['d1', 'd2'], 'true_positives' => 3]),
        ]);
        $chainRow = $this->row('r3', '002-vague', 'escalate', 'passed', null);
        $chainRow['escalation_chain'] = ['haiku55', 'sonnet55'];
        $chainRow['iterations'] = [
            ['index' => 1, 'model_id_reported' => 'claude-haiku-5-5', 'evaluator_outcome' => 'failed', 'cost_usd' => 0.05],
            ['index' => 2, 'model_id_reported' => 'claude-sonnet-5-5', 'evaluator_outcome' => 'passed', 'cost_usd' => 0.30],
        ];
        $chainRow['passed_first_iteration'] = false;
        $this->writeResults('results/b.jsonl', [$chainRow]);
        $this->writeManifest(['c1' => ['kind' => 'capacity', 'results' => 'results/a.jsonl'], 'c2' => ['kind' => 'capacity', 'results' => 'results/b.jsonl']]);

        $report = new CampaignReport($this->root);
        $writer = new \LlmDispatch\Runner\Report\CampaignReportWriter();
        $md1 = $writer->render('c1', $report->campaigns()['c1'], $report->cells($report->rows($report->campaigns()['c1'])), '2026-10-31T00:00:00Z');
        $md2 = $writer->render('c2', $report->campaigns()['c2'], $report->cells($report->rows($report->campaigns()['c2'])), '2026-10-31T00:00:00Z');

        $this->assertStringContainsString('recall hard mean (min)', $md1);
        $this->assertStringContainsString('0.75 (0.50)', $md1);
        $this->assertStringContainsString('oss-history 0.70', $md1);
        $this->assertStringNotContainsString('recall hard', $md2, 'implementation campaign: no hard-recall column');
        $this->assertStringContainsString('haiku55 > sonnet55', $md2);
        $this->assertStringContainsString('haiku55 0 · sonnet55 1', $md2, 'passed-at-rung breakdown');
    }

    public function testPipelineRowsCostPlannerPlusExecutorAndRenderThePlannerLine(): void
    {
        $pipe = function (string $id, float $plannerCost, int $planLines, int $strayLines): array {
            $r = $this->row($id, '002-vague', 'plan-fable52', 'passed', null);
            $r['iterations'] = [['index' => 1, 'model_id_reported' => 'claude-haiku-5-5', 'evaluator_outcome' => 'passed', 'cost_usd' => 0.05]];
            $r['pipeline'] = ['planner' => 'fable52', 'executor' => 'haiku55'];
            $r['planner'] = ['cost_usd' => $plannerCost, 'plan_lines' => $planLines, 'stray_lines' => $strayLines];
            return $r;
        };
        $this->writeResults('results/a.jsonl', [$pipe('r1', 2.0, 40, 0), $pipe('r2', 3.0, 60, 12)]);
        $this->writeManifest(['c1' => ['kind' => 'capacity', 'results' => 'results/a.jsonl']]);

        $report = new CampaignReport($this->root);
        $cells = $report->cells($report->rows($report->campaigns()['c1']));
        $md = (new \LlmDispatch\Runner\Report\CampaignReportWriter())->render('c1', $report->campaigns()['c1'], $cells, '2026-12-23T00:00:00Z');

        $this->assertSame(
            [2.55, 2.5, true],
            [round($cells['002-vague']['plan-fable52']->meanCostUsd, 4), $cells['002-vague']['plan-fable52']->meanPlannerCostUsd,
                str_contains($md, '`002-vague` · `plan-fable52` = fable52 > haiku55 · planner $2.50 of $2.55/run · plan 50 lines · stray changes 1/2')],
        );
    }

    public function testReportCommandLeavesAFragmentAloneWhenOnlyTheTimestampWouldChange(): void
    {
        $this->writeResults('results/a.jsonl', [$this->row('r1', '003-x', 'haiku55', 'passed', null)]);
        $this->writeManifest(['c1' => ['kind' => 'capacity', 'results' => 'results/a.jsonl']]);
        $outDir = $this->root . '/gen';
        $report = new CampaignReport($this->root);
        $cmd = new \LlmDispatch\Runner\Cli\Command\ReportCampaignsCommand($report, new \LlmDispatch\Runner\Report\CampaignReportWriter(), $this->root, $outDir);

        ob_start();
        $cmd->run([]);
        ob_end_clean();
        $first = (string) file_get_contents($outDir . '/c1.md');
        $this->assertStringContainsString('generated: ', $first);
        $stamp = filemtime($outDir . '/c1.md');
        touch($outDir . '/c1.md', $stamp - 100);

        ob_start();
        $cmd->run([]);
        $out = (string) ob_get_clean();

        $this->assertSame($first, (string) file_get_contents($outDir . '/c1.md'), 'content and its original timestamp are kept');
        $this->assertSame($stamp - 100, filemtime($outDir . '/c1.md'), 'the file was not rewritten');
        $this->assertStringContainsString('"unchanged"', $out);
    }

    /** @return array<string, mixed> */
    private function localModelRow(): array
    {
        $row = $this->row('r1', '103-code-review', 'qwen38', 'passed', ['recall' => 0.75, 'precision_adjusted' => 0.8, 'precision_mechanical' => 0.6, 'missed_defect_ids' => ['d1']]);
        $row['provider'] = 'ollama';
        $row['model_id'] = 'qwen3.8:27b-mlx@5642e97495e1';
        $row['wall_clock_subagent_s'] = 1500;
        $row['iterations'] = [[
            'index' => 1, 'model_id_reported' => 'qwen3.8:27b-mlx@5642e97495e1', 'evaluator_outcome' => 'passed', 'cost_usd' => 0.0,
            'tokens_out' => 9000, 'wall_clock_s' => 1500, 'harness' => ['name' => 'runner-tool-loop', 'version' => 1, 'steps' => 40],
        ]];
        return $row;
    }

    public function testLocalModelRowIsScoredLikeAnyOtherRow(): void
    {
        $this->writeResults('results/a.jsonl', [$this->localModelRow()]);
        $this->writeManifest(['c1' => ['kind' => 'capacity', 'results' => 'results/a.jsonl']]);

        $report = new CampaignReport($this->root);
        $cell = $report->cells($report->rows($report->campaigns()['c1']))['103-code-review']['qwen38'];

        $this->assertSame([1, 1, 0.75], [$cell->nScored, $cell->nPassed, $cell->meanRecall]);
    }

    public function testWriterRendersALocalModelCellWithZeroCostAndItsWallClock(): void
    {
        $this->writeResults('results/a.jsonl', [$this->localModelRow()]);
        $this->writeManifest(['c1' => ['kind' => 'capacity', 'results' => 'results/a.jsonl']]);

        $report = new CampaignReport($this->root);
        $md = (new \LlmDispatch\Runner\Report\CampaignReportWriter())->render('c1', $report->campaigns()['c1'], $report->cells($report->rows($report->campaigns()['c1'])), '2026-11-06T00:00:00Z');

        $this->assertMatchesRegularExpression('/^\| 103-code-review \| qwen38 \| 1 \|.*\| \$0\.00 \|.*\| 1500 \|$/m', $md);
    }

    /**
     * @param ?array<string, mixed> $metrics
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
