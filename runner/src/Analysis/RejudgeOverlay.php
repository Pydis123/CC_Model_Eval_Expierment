<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Analysis;

/**
 * Replaces a result row's judge-dependent `metrics` with those of a re-judge
 * (`runner/bin/rejudge` rows), the way the campaign report does when the
 * manifest names re-judge files: for each run id the highest
 * `judge_prompt_version` wins, and the version is stamped into the metrics.
 * Rows without a re-judge are returned unchanged.
 */
final class RejudgeOverlay
{
    /**
     * @param list<array<string, mixed>> $rows result rows with `run_id`
     * @param list<array<string, mixed>> $rejudgeRows rows of one or more re-judge files
     * @return list<array<string, mixed>>
     */
    public static function apply(array $rows, array $rejudgeRows): array
    {
        $best = [];
        foreach ($rejudgeRows as $rj) {
            $runId = (string) ($rj['run_id'] ?? '');
            if ($runId === '' || !is_array($rj['metrics'] ?? null)) {
                continue;
            }
            $version = (int) ($rj['judge_prompt_version'] ?? 0);
            if (isset($best[$runId]) && $best[$runId]['version'] >= $version) {
                continue;
            }
            $metrics = $rj['metrics'];
            $metrics['judge_prompt_version'] = $version;
            $best[$runId] = ['version' => $version, 'metrics' => $metrics];
        }

        foreach ($rows as $i => $row) {
            $runId = (string) ($row['run_id'] ?? '');
            if (isset($best[$runId])) {
                $rows[$i]['metrics'] = $best[$runId]['metrics'];
            }
        }
        return $rows;
    }
}
