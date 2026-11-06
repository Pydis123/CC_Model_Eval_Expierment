<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Analysis;

/**
 * Does a candidate find what the baseline misses? For every seeded defect at
 * least one baseline run missed, how many runs of each candidate tier found
 * it. Computed from the per-run metrics alone: no judge call, no ground truth.
 *
 * By default a run missed a defect when the defect is in its
 * `missed_defect_ids` and the judge did not credit it
 * (`judge_credited_defect_ids`: the defect observed from another line or
 * file). The mechanical view ignores the judge and counts every
 * `missed_defect_ids` entry, which is the view the detection matrices print.
 */
final class ComplementTable
{
    /**
     * @param list<array<string, mixed>> $baselineRows result rows of one task
     * @param array<string, list<array<string, mixed>>> $candidateRowsByTier result rows of the same task
     * @param bool $judgeCreditCounts false for the mechanical view
     * @return list<array{defect: string, baseline_missed: int, baseline_runs: int, candidates: array<string, array{found: int, runs: int}>}>
     *         most often missed first
     */
    public static function build(array $baselineRows, array $candidateRowsByTier, bool $judgeCreditCounts = true): array
    {
        $missedBy = [];
        foreach ($baselineRows as $row) {
            foreach (self::missed($row, $judgeCreditCounts) as $defect) {
                $missedBy[$defect] = ($missedBy[$defect] ?? 0) + 1;
            }
        }
        ksort($missedBy);
        arsort($missedBy);

        $table = [];
        foreach ($missedBy as $defect => $count) {
            $candidates = [];
            foreach ($candidateRowsByTier as $tier => $rows) {
                $candidates[$tier] = [
                    'found' => count(array_filter($rows, static fn(array $row): bool => !in_array($defect, self::missed($row, $judgeCreditCounts), true))),
                    'runs' => count($rows),
                ];
            }
            $table[] = ['defect' => (string) $defect, 'baseline_missed' => $count, 'baseline_runs' => count($baselineRows), 'candidates' => $candidates];
        }
        return $table;
    }

    /**
     * @param array<string, mixed> $row
     * @return list<string>
     */
    private static function missed(array $row, bool $judgeCreditCounts): array
    {
        return array_values(array_diff(
            (array) ($row['metrics']['missed_defect_ids'] ?? []),
            $judgeCreditCounts ? (array) ($row['metrics']['judge_credited_defect_ids'] ?? []) : [],
        ));
    }
}
