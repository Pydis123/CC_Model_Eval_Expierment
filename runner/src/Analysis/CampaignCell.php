<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Analysis;

/**
 * One (task, tier) cell of a campaign, computed from raw result rows.
 *
 * Unlike CellStats this accepts any N, keeps rerouted and errored runs out of
 * the pass denominator but counts them, and carries the findings-task numbers
 * (recall distribution, mechanical and adjusted precision, judge verdict
 * totals, per-defect miss counts) next to cost and wall-clock.
 */
final class CampaignCell
{
    public readonly int $nRows;
    public readonly int $nScored;
    public readonly int $nRerouted;
    public readonly int $nErrored;
    public readonly int $nPassed;
    public readonly int $nPassedFirstIteration;
    public readonly int $nPassedAtRecall08;
    public readonly int $nPassedAtRecall09;
    public readonly ?float $meanRecall;
    public readonly ?float $minRecall;
    public readonly ?float $maxRecall;
    public readonly ?float $meanRecallJudgeCredited;
    public readonly ?float $meanPrecisionMechanical;
    public readonly ?float $meanPrecisionAdjusted;
    public readonly int $hallucinations;
    public readonly int $realUnseeded;
    public readonly int $duplicates;
    public readonly float $meanCostUsd;
    /** null when no row carries a judge cost (pre-v5 data) */
    public readonly ?float $meanJudgeCostUsd;
    public readonly float $meanWallClockS;
    public readonly float $meanTokensOut;
    public readonly float $meanIterations;
    /** @var array<string, int> defect id => runs that missed it */
    public readonly array $missedCounts;
    /** @var list<int> distinct judge prompt versions among the scored rows (1 when absent) */
    public readonly array $judgePromptVersions;
    /** @var list<string> distinct model ids reported */
    public readonly array $modelIds;

    /**
     * @param list<array<string, mixed>> $rows raw result rows of one (task, tier)
     */
    public function __construct(public readonly array $rows)
    {
        $this->nRows = count($rows);
        $scored = [];
        $rerouted = 0;
        $errored = 0;
        foreach ($rows as $r) {
            $disposition = (string) ($r['dispatch_disposition'] ?? 'completed');
            if ($disposition === 'model_rerouted' || $disposition === 'rerouted') {
                $rerouted++;
                continue;
            }
            if ($disposition === 'error' || $disposition === 'contaminated' || ($r['outcome'] ?? '') === 'error') {
                $errored++;
                continue;
            }
            $scored[] = $r;
        }
        $this->nScored = count($scored);
        $this->nRerouted = $rerouted;
        $this->nErrored = $errored;

        $passed = 0;
        $passedFirst = 0;
        $passed08 = 0;
        $passed09 = 0;
        $recall = [];
        $recallJc = [];
        $precMech = [];
        $precAdj = [];
        $hall = 0;
        $real = 0;
        $dup = 0;
        $cost = [];
        $judgeCost = [];
        $wall = [];
        $tokensOut = [];
        $iters = [];
        $missed = [];
        $versions = [];
        $models = [];
        foreach ($scored as $r) {
            $isPassed = ($r['outcome'] ?? '') === 'passed';
            $passed += $isPassed ? 1 : 0;
            $passedFirst += self::passedFirstIteration($r) ? 1 : 0;
            $cost[] = self::costUsd($r);
            $wall[] = (float) ($r['wall_clock_subagent_s'] ?? 0);
            $tokensOut[] = (float) ($r['tokens_subagent_out'] ?? 0);
            $iters[] = (float) ($r['iterations_used'] ?? count($r['iterations'] ?? []));
            $models[(string) ($r['model_id'] ?? '')] = true;

            $m = $r['metrics'] ?? null;
            if (!is_array($m) || !isset($m['recall'])) {
                continue;
            }
            $rec = (float) $m['recall'];
            $recall[] = $rec;
            $passed08 += ($isPassed && $rec >= 0.8 - 1e-9) ? 1 : 0;
            $passed09 += ($isPassed && $rec >= 0.9 - 1e-9) ? 1 : 0;
            if (isset($m['recall_judge_credited'])) {
                $recallJc[] = (float) $m['recall_judge_credited'];
            }
            if (isset($m['precision_mechanical'])) {
                $precMech[] = (float) $m['precision_mechanical'];
            }
            if (isset($m['precision_adjusted'])) {
                $precAdj[] = (float) $m['precision_adjusted'];
            }
            $hall += (int) ($m['hallucinations'] ?? 0);
            $real += (int) ($m['real_unseeded'] ?? 0);
            $dup += (int) ($m['duplicates'] ?? 0);
            if (isset($m['judge_cost_usd'])) {
                $judgeCost[] = (float) $m['judge_cost_usd'];
            }
            foreach ($m['missed_defect_ids'] ?? [] as $id) {
                $missed[(string) $id] = ($missed[(string) $id] ?? 0) + 1;
            }
            $versions[(int) ($m['judge_prompt_version'] ?? 1)] = true;
        }
        ksort($missed);
        ksort($versions);
        unset($models['']);

        $this->nPassed = $passed;
        $this->nPassedFirstIteration = $passedFirst;
        $this->nPassedAtRecall08 = $passed08;
        $this->nPassedAtRecall09 = $passed09;
        $this->meanRecall = self::mean($recall);
        $this->minRecall = $recall === [] ? null : min($recall);
        $this->maxRecall = $recall === [] ? null : max($recall);
        $this->meanRecallJudgeCredited = self::mean($recallJc);
        $this->meanPrecisionMechanical = self::mean($precMech);
        $this->meanPrecisionAdjusted = self::mean($precAdj);
        $this->hallucinations = $hall;
        $this->realUnseeded = $real;
        $this->duplicates = $dup;
        $this->meanCostUsd = self::mean($cost) ?? 0.0;
        $this->meanJudgeCostUsd = self::mean($judgeCost);
        $this->meanWallClockS = self::mean($wall) ?? 0.0;
        $this->meanTokensOut = self::mean($tokensOut) ?? 0.0;
        $this->meanIterations = self::mean($iters) ?? 0.0;
        $this->missedCounts = $missed;
        $this->judgePromptVersions = array_keys($versions);
        $this->modelIds = array_keys($models);
    }

    public function hasFindings(): bool
    {
        return $this->meanRecall !== null;
    }

    /**
     * @param array<string, mixed> $r
     */
    public static function costUsd(array $r): float
    {
        $sum = 0.0;
        foreach ($r['iterations'] ?? [] as $it) {
            $sum += (float) ($it['cost_usd'] ?? 0);
        }
        return $sum;
    }

    /**
     * Rows from v5 on carry passed_first_iteration; older rows are read from the
     * first iteration's evaluator outcome.
     *
     * @param array<string, mixed> $r
     */
    private static function passedFirstIteration(array $r): bool
    {
        if (array_key_exists('passed_first_iteration', $r)) {
            return (bool) $r['passed_first_iteration'];
        }
        $first = $r['iterations'][0] ?? null;
        return is_array($first) && ($first['evaluator_outcome'] ?? '') === 'passed';
    }

    /**
     * @param list<float> $values
     */
    private static function mean(array $values): ?float
    {
        return $values === [] ? null : array_sum($values) / count($values);
    }
}
