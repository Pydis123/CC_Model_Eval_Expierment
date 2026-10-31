<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Analysis;

/**
 * Agreement between two judges on the same stored finding lists (v5 P8).
 *
 * The first file is a results file (or a re-judge file) whose rows carry
 * `metrics.findings` with a per-finding `status`; the second is a re-judge
 * file produced from the first with another judge_model. Findings are aligned
 * by position (rejudge feeds the stored list in order) and checked by
 * file + line; only findings the first judge decided (`judge:*`) are compared,
 * mechanically matched ones are not verdicts.
 */
final class JudgeAgreement
{
    /**
     * @param list<array<string, mixed>> $original
     * @param list<array<string, mixed>> $second
     * @return array<string, array{compared: int, overall_agreement: ?float, by_original: array<string, array{n: int, agree: int}>, matrix: array<string, array<string, int>>, misaligned: list<string>, missing_in_second: list<string>}>
     */
    public function compare(array $original, array $second): array
    {
        $secondByRun = [];
        foreach ($second as $r) {
            $secondByRun[(string) ($r['run_id'] ?? '')] = $r;
        }

        $out = [];
        foreach ($original as $r) {
            $task = (string) ($r['task_id'] ?? '');
            $runId = (string) ($r['run_id'] ?? '');
            $out[$task] ??= ['compared' => 0, 'overall_agreement' => null, 'by_original' => [], 'matrix' => [], 'misaligned' => [], 'missing_in_second' => []];
            if (!isset($secondByRun[$runId])) {
                $out[$task]['missing_in_second'][] = $runId;
                continue;
            }
            $a = array_values((array) ($r['metrics']['findings'] ?? []));
            $b = array_values((array) ($secondByRun[$runId]['metrics']['findings'] ?? []));
            if (count($a) !== count($b) || !self::aligned($a, $b)) {
                $out[$task]['misaligned'][] = $runId;
                continue;
            }
            foreach ($a as $i => $fa) {
                $va = self::verdict($fa);
                if ($va === null) {
                    continue;
                }
                $vb = self::verdict($b[$i]) ?? (string) ($b[$i]['status'] ?? '?');
                $out[$task]['compared']++;
                $out[$task]['by_original'][$va] ??= ['n' => 0, 'agree' => 0];
                $out[$task]['by_original'][$va]['n']++;
                $out[$task]['by_original'][$va]['agree'] += $va === $vb ? 1 : 0;
                $out[$task]['matrix'][$va][$vb] = ($out[$task]['matrix'][$va][$vb] ?? 0) + 1;
            }
        }
        foreach ($out as &$t) {
            $agree = array_sum(array_column($t['by_original'], 'agree'));
            $t['overall_agreement'] = $t['compared'] > 0 ? $agree / $t['compared'] : null;
        }
        unset($t);

        return $out;
    }

    /**
     * @param array<string, array{compared: int, overall_agreement: ?float, by_original: array<string, array{n: int, agree: int}>, matrix: array<string, array<string, int>>, misaligned: list<string>, missing_in_second: list<string>}> $report
     */
    public function render(array $report, string $firstJudge, string $secondJudge): string
    {
        $lines = ["# Judge agreement: `{$firstJudge}` vs `{$secondJudge}`", ''];
        foreach ($report as $task => $t) {
            $lines[] = "## `{$task}`";
            $lines[] = '';
            $lines[] = sprintf('Judge-decided findings compared: %d. Overall agreement: %s.', $t['compared'],
                $t['overall_agreement'] === null ? '—' : sprintf('%.0f %%', 100 * $t['overall_agreement']));
            $lines[] = '';
            $lines[] = '| first judge said | n | second judge agrees | agreement |';
            $lines[] = '| --- | --- | --- | --- |';
            foreach (['real_unseeded', 'hallucination', 'duplicate', 'matches_seeded'] as $v) {
                if (!isset($t['by_original'][$v])) {
                    continue;
                }
                $n = $t['by_original'][$v]['n'];
                $agree = $t['by_original'][$v]['agree'];
                $lines[] = sprintf('| %s | %d | %d | %.0f %% |', $v, $n, $agree, $n > 0 ? 100 * $agree / $n : 0);
            }
            $lines[] = '';
            if (isset($t['by_original']['real_unseeded'])) {
                $ru = $t['by_original']['real_unseeded'];
                $rate = $ru['n'] > 0 ? $ru['agree'] / $ru['n'] : 0.0;
                $lines[] = $rate < 0.7
                    ? sprintf('`real_unseeded` agreement %.0f %% is **below the 70 %% rule** (P8): the precision claims for this task are withdrawn until the triage prompt is fixed.', 100 * $rate)
                    : sprintf('`real_unseeded` agreement %.0f %% meets the 70 %% rule (P8); the precision figures for this task stand, with the second judge as the check.', 100 * $rate);
                $lines[] = '';
            }
            if ($t['matrix'] !== []) {
                $cols = [];
                foreach ($t['matrix'] as $row) {
                    foreach ($row as $vb => $_) {
                        $cols[$vb] = true;
                    }
                }
                $cols = array_keys($cols);
                sort($cols);
                $lines[] = '| first \\ second | ' . implode(' | ', $cols) . ' |';
                $lines[] = '| --- |' . str_repeat(' --- |', count($cols));
                foreach ($t['matrix'] as $va => $row) {
                    $cells = [];
                    foreach ($cols as $vb) {
                        $cells[] = (string) ($row[$vb] ?? 0);
                    }
                    $lines[] = "| {$va} | " . implode(' | ', $cells) . ' |';
                }
                $lines[] = '';
            }
            if ($t['misaligned'] !== []) {
                $lines[] = 'Runs whose finding lists did not align (skipped): ' . implode(', ', $t['misaligned']) . '.';
                $lines[] = '';
            }
            if ($t['missing_in_second'] !== []) {
                $lines[] = 'Runs not yet in the second file: ' . implode(', ', $t['missing_in_second']) . '.';
                $lines[] = '';
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param list<array<string, mixed>> $a
     * @param list<array<string, mixed>> $b
     */
    private static function aligned(array $a, array $b): bool
    {
        foreach ($a as $i => $fa) {
            if ((string) ($fa['file'] ?? '') !== (string) ($b[$i]['file'] ?? '') || (int) ($fa['line'] ?? 0) !== (int) ($b[$i]['line'] ?? 0)) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<string, mixed> $f
     */
    private static function verdict(array $f): ?string
    {
        $status = (string) ($f['status'] ?? '');
        return str_starts_with($status, 'judge:') ? substr($status, strlen('judge:')) : null;
    }
}
