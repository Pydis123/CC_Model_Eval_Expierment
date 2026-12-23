<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Report;

use LlmDispatch\Runner\Analysis\CampaignCell;

/**
 * Markdown fragment for one campaign: a cell table (pass, first-iteration
 * pass, recall distribution, mechanical and adjusted precision, cost), and for
 * findings tasks a stricter-threshold table, the detection matrix (defect id ×
 * tier, found / N) and the union-of-k simulation. Variable N is printed as it
 * is; rerouted and errored runs are listed, never counted as passes.
 */
final class CampaignReportWriter
{
    /**
     * @param array<string, mixed> $campaign manifest entry
     * @param array<string, array<string, CampaignCell>> $cells
     */
    public function render(string $name, array $campaign, array $cells, string $generatedAt): string
    {
        $md = new MarkdownBuilder();
        $md->h2(sprintf('Campaign `%s`', $name));

        $meta = [];
        foreach (['date', 'lineup', 'kind', 'registered', 'judge_model'] as $key) {
            if (isset($campaign[$key]) && is_scalar($campaign[$key])) {
                $meta[] = sprintf('%s: %s', $key, (string) $campaign[$key]);
            }
        }
        if (isset($campaign['effort']) && is_array($campaign['effort'])) {
            $pairs = [];
            foreach ($campaign['effort'] as $tier => $effort) {
                $pairs[] = "{$tier}={$effort}";
            }
            $meta[] = 'effort: ' . implode(', ', $pairs);
        }
        $sources = [(string) ($campaign['results'] ?? '')];
        foreach ((array) ($campaign['rejudge'] ?? []) as $f) {
            $sources[] = (string) $f . ' (re-judge)';
        }
        $meta[] = 'sources: ' . implode(', ', array_map(static fn(string $s): string => "`{$s}`", $sources));
        $meta[] = "generated: {$generatedAt}";
        $md->paragraph(implode(' · ', $meta));
        if (isset($campaign['notes'])) {
            $md->paragraph((string) $campaign['notes']);
        }

        $anyFindings = false;
        $rows = [];
        foreach ($cells as $task => $tiers) {
            foreach ($tiers as $tier => $c) {
                $anyFindings = $anyFindings || $c->hasFindings();
                $extra = [];
                if ($c->nRerouted > 0) {
                    $extra[] = "{$c->nRerouted} rerouted";
                }
                if ($c->nErrored > 0) {
                    $extra[] = "{$c->nErrored} error";
                }
                $rows[] = [
                    $task,
                    $tier,
                    $c->nScored . ($extra !== [] ? ' (+' . implode(', ', $extra) . ')' : ''),
                    sprintf('%d/%d', $c->nPassed, $c->nScored),
                    sprintf('%d/%d', $c->nPassedFirstIteration, $c->nScored),
                    $c->hasFindings() ? sprintf('%.2f (%.2f–%.2f)', $c->meanRecall, $c->minRecall, $c->maxRecall) : '—',
                    $c->meanPrecisionMechanical !== null ? sprintf('%.2f', $c->meanPrecisionMechanical) : '—',
                    $c->meanPrecisionAdjusted !== null ? sprintf('%.2f', $c->meanPrecisionAdjusted) : '—',
                    sprintf('$%.2f', $c->meanCostUsd),
                    $c->meanJudgeCostUsd !== null ? sprintf('$%.2f', $c->meanJudgeCostUsd) : '—',
                    sprintf('%.0f', $c->meanWallClockS),
                ];
            }
        }
        $md->table(
            ['task', 'tier', 'N scored', 'pass', 'pass iter 1', 'recall mean (min–max)', 'prec. mech.', 'prec. adj.', '$/run', 'judge $/run', 'wall s'],
            $rows,
        );
        $md->paragraph('`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); '
            . '`$/run` is the subagent\'s list-price cost summed over its iterations, judge cost separate. '
            . 'Rerouted and errored runs are listed in `N scored` and excluded from every rate.');

        // Pipelines (v8): what the planner cost and wrote.
        $pipelineLines = [];
        foreach ($cells as $task => $tiers) {
            foreach ($tiers as $tier => $c) {
                if ($c->pipeline === null) {
                    continue;
                }
                $pipelineLines[] = sprintf('`%s` · `%s` = %s > %s · planner $%.2f of $%.2f/run · plan %d lines · stray changes %d/%d',
                    $task, $tier, $c->pipeline['planner'], $c->pipeline['executor'], (float) $c->meanPlannerCostUsd, $c->meanCostUsd,
                    (int) round((float) $c->meanPlanLines), $c->nPlannerStray, $c->nScored);
            }
        }
        if ($pipelineLines !== []) {
            $md->h3('Pipelines: planner then executor');
            foreach ($pipelineLines as $line) {
                $md->paragraph($line);
            }
            $md->paragraph('A pipeline run has the planner write a plan and the executor implement it; `$/run` above is planner plus executor. '
                . 'Stray changes are files the planner changed besides its plan; they were discarded before the executor ran.');
        }

        // Escalation chains: which rung passed.
        $chainLines = [];
        foreach ($cells as $task => $tiers) {
            foreach ($tiers as $tier => $c) {
                if ($c->escalationChain === null) {
                    continue;
                }
                $parts = [];
                foreach ([...$c->escalationChain, 'none'] as $rung) {
                    if ($rung === 'none' && !isset($c->passedAtRung['none'])) {
                        continue;
                    }
                    $parts[] = sprintf('%s %d', $rung, $c->passedAtRung[$rung] ?? 0);
                }
                $chainLines[] = sprintf('`%s` · `%s` = %s · passed at rung: %s', $task, $tier, implode(' > ', $c->escalationChain), implode(' · ', $parts));
            }
        }
        if ($chainLines !== []) {
            $md->h3('Escalation chains: rung that passed');
            foreach ($chainLines as $line) {
                $md->paragraph($line);
            }
            $md->paragraph('Iteration i of a chain run is dispatched to the chain\'s i-th tier; `$/run` above is the whole chain\'s cost, '
                . 'so it is the cost of the policy, not of the tier that finally passed. `none` = no rung passed.');
        }

        if (!$anyFindings) {
            return $md->build();
        }

        // Stricter thresholds.
        $md->h3('Findings tasks: pass at stricter recall thresholds');
        $thr = [];
        $versions = [];
        $anyHard = false;
        foreach ($cells as $tiers) {
            foreach ($tiers as $c) {
                $anyHard = $anyHard || $c->meanRecallHard !== null || $c->recallByProvenance !== [];
            }
        }
        foreach ($cells as $task => $tiers) {
            foreach ($tiers as $tier => $c) {
                if (!$c->hasFindings()) {
                    continue;
                }
                $line = [$task, $tier, sprintf('%d/%d', $c->nPassed, $c->nScored), sprintf('%d/%d', $c->nPassedAtRecall08, $c->nScored),
                    sprintf('%d/%d', $c->nPassedAtRecall09, $c->nScored),
                    $c->meanRecallJudgeCredited !== null ? sprintf('%.2f', $c->meanRecallJudgeCredited) : '—'];
                if ($anyHard) {
                    $line[] = $c->meanRecallHard !== null ? sprintf('%.2f (%.2f)', $c->meanRecallHard, $c->minRecallHard) : '—';
                    $prov = [];
                    foreach ($c->recallByProvenance as $tag => $value) {
                        $prov[] = sprintf('%s %.2f', $tag, $value);
                    }
                    $line[] = $prov === [] ? '—' : implode(', ', $prov);
                }
                $thr[] = [...$line, (string) $c->hallucinations, (string) $c->realUnseeded, (string) $c->duplicates];
                foreach ($c->judgePromptVersions as $v) {
                    $versions[$v] = true;
                }
            }
        }
        $headers = ['task', 'tier', 'recall ≥ 0.5', 'recall ≥ 0.8', 'recall ≥ 0.9', 'recall judge-credited'];
        if ($anyHard) {
            $headers[] = 'recall hard mean (min)';
            $headers[] = 'recall by provenance';
        }
        $md->table([...$headers, 'halluc.', 'real unseeded', 'dup.'], $thr);
        ksort($versions);
        $md->paragraph('Judge prompt version(s) in these rows: ' . implode(', ', array_keys($versions))
            . '. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell\'s runs.'
            . ($anyHard ? ' `recall hard` is recall over the defects tagged `difficulty: hard` in the ground truth; `recall by provenance` splits recall by who conceived the defect.' : ''));

        // Detection matrix.
        $md->h3('Detection matrix (seeded defect id × tier, found / N scored)');
        foreach ($cells as $task => $tiers) {
            $ids = [];
            $any = false;
            foreach ($tiers as $c) {
                if (!$c->hasFindings()) {
                    continue;
                }
                $any = true;
                foreach ($c->missedCounts as $id => $_) {
                    $ids[$id] = true;
                }
            }
            if (!$any) {
                continue;
            }
            ksort($ids);
            if ($ids === []) {
                $md->paragraph("`{$task}`: every seeded defect was found by every scored run of every tier.");
                continue;
            }
            $md->paragraph("`{$task}` — defects missed at least once:");
            $headers = array_merge(['defect id'], array_keys($tiers));
            $matrix = [];
            foreach (array_keys($ids) as $id) {
                $line = [$id];
                foreach ($tiers as $c) {
                    $n = $c->nScored;
                    $line[] = $c->hasFindings() ? sprintf('%d/%d', $n - ($c->missedCounts[$id] ?? 0), $n) : '—';
                }
                $matrix[] = $line;
            }
            $md->table($headers, $matrix);
        }

        // Union of k runs of the cheapest tier vs one run of the priciest.
        $md->h3('Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest');
        $union = [];
        foreach ($cells as $task => $tiers) {
            $withFindings = array_filter($tiers, static fn(CampaignCell $c): bool => $c->hasFindings() && $c->nScored >= 3);
            if (count($withFindings) < 2) {
                continue;
            }
            uasort($withFindings, static fn(CampaignCell $a, CampaignCell $b): int => $a->meanCostUsd <=> $b->meanCostUsd);
            $cheapTier = (string) array_key_first($withFindings);
            $dearTier = (string) array_key_last($withFindings);
            $cheap = $withFindings[$cheapTier];
            $dear = $withFindings[$dearTier];
            $total = $this->totalDefects($cheap);
            if ($total === 0) {
                continue;
            }
            $missedSets = [];
            foreach ($cheap->rows as $r) {
                if (isset($r['metrics']['recall'])) {
                    $missedSets[] = array_map('strval', $r['metrics']['missed_defect_ids'] ?? []);
                }
            }
            foreach ([2, 3] as $k) {
                if (count($missedSets) < $k) {
                    continue;
                }
                $recalls = [];
                foreach ($this->combinations(range(0, count($missedSets) - 1), $k) as $combo) {
                    $inter = null;
                    foreach ($combo as $i) {
                        $inter = $inter === null ? $missedSets[$i] : array_values(array_intersect($inter, $missedSets[$i]));
                    }
                    $recalls[] = 1 - count($inter ?? []) / $total;
                }
                $union[] = [$task, "{$k} × {$cheapTier}", sprintf('%.2f (%.2f–%.2f)', array_sum($recalls) / count($recalls), min($recalls), max($recalls)),
                    sprintf('$%.2f', $k * $cheap->meanCostUsd), "1 × {$dearTier}", sprintf('%.2f', $dear->meanRecall), sprintf('$%.2f', $dear->meanCostUsd)];
            }
        }
        if ($union === []) {
            $md->paragraph('Not computable: needs at least two tiers with ≥ 3 scored findings runs on the same task.');
        } else {
            $md->table(['task', 'union', 'union recall mean (min–max)', 'union $/run', 'vs', 'recall', '$/run'], $union);
            $md->paragraph('Union recall = seeded defects found by at least one of the k runs (all k-subsets of the cell\'s runs). '
                . 'Union precision is not simulated here; it needs the stored finding lists merged and re-judged (v5 P6).');
        }

        return $md->build();
    }

    private function totalDefects(CampaignCell $cell): int
    {
        $max = 0;
        foreach ($cell->rows as $r) {
            $m = $r['metrics'] ?? null;
            if (is_array($m) && isset($m['recall'])) {
                $max = max($max, (int) ($m['true_positives'] ?? 0) + count($m['missed_defect_ids'] ?? []));
            }
        }
        return $max;
    }

    /**
     * @param list<int> $items
     * @return list<list<int>>
     */
    private function combinations(array $items, int $k): array
    {
        if ($k === 0) {
            return [[]];
        }
        $out = [];
        $n = count($items);
        for ($i = 0; $i <= $n - $k; $i++) {
            foreach ($this->combinations(array_slice($items, $i + 1), $k - 1) as $rest) {
                $out[] = array_merge([$items[$i]], $rest);
            }
        }
        return $out;
    }
}
