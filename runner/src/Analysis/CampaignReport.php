<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Analysis;

use RuntimeException;

/**
 * Reads results/campaigns.json and turns one campaign's result rows into
 * (task, tier) cells. Reads aggregate rows only: no task prompt, no ground
 * truth; defect ids are opaque labels.
 *
 * A campaign entry may name re-judge files (`rejudge`: list of paths written by
 * runner/bin/rejudge). For every run_id they contain, the row's `metrics` are
 * replaced by the re-judged metrics and its outcome by `passed_rejudged`, the
 * highest `judge_prompt_version` winning. The source results files are read
 * as they are; nothing is written.
 */
final class CampaignReport
{
    public function __construct(private readonly string $repoRoot) {}

    /**
     * @return array<string, array<string, mixed>> campaign name => manifest entry
     */
    public function campaigns(): array
    {
        $path = $this->repoRoot . '/results/campaigns.json';
        if (!is_file($path)) {
            throw new RuntimeException("manifest missing: {$path}");
        }
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $campaigns = $data['campaigns'] ?? null;
        if (!is_array($campaigns)) {
            throw new RuntimeException("manifest has no 'campaigns' object: {$path}");
        }
        /** @var array<string, array<string, mixed>> $campaigns */
        return $campaigns;
    }

    /**
     * @param array<string, mixed> $campaign manifest entry
     * @return list<array<string, mixed>> result rows, last row per run_id, re-judge applied
     */
    public function rows(array $campaign): array
    {
        $results = $campaign['results'] ?? null;
        if (!is_string($results)) {
            return [];
        }
        $byRun = [];
        foreach ($this->readJsonl($results) as $row) {
            if (isset($row['run_id'], $row['task_id'])) {
                $byRun[(string) $row['run_id']] = $row;
            }
        }

        $applied = [];
        foreach ((array) ($campaign['rejudge'] ?? []) as $rejudgeFile) {
            foreach ($this->readJsonl((string) $rejudgeFile) as $rj) {
                $runId = (string) ($rj['run_id'] ?? '');
                if (!isset($byRun[$runId]) || !is_array($rj['metrics'] ?? null)) {
                    continue;
                }
                $version = (int) ($rj['judge_prompt_version'] ?? 0);
                if (($applied[$runId] ?? -1) >= $version) {
                    continue;
                }
                $applied[$runId] = $version;
                $metrics = $rj['metrics'];
                $metrics['judge_prompt_version'] = $version;
                $byRun[$runId]['metrics'] = $metrics;
                if (array_key_exists('passed_rejudged', $rj)) {
                    $byRun[$runId]['outcome'] = $rj['passed_rejudged'] ? 'passed' : 'failed';
                    // A single-iteration run's first-iteration pass is its pass.
                    if (count($byRun[$runId]['iterations'] ?? []) <= 1) {
                        $byRun[$runId]['passed_first_iteration'] = (bool) $rj['passed_rejudged'];
                    }
                }
                $byRun[$runId]['rejudged_from'] = $rejudgeFile;
            }
        }

        return array_values($byRun);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, array<string, CampaignCell>> task id => tier => cell (tasks sorted, tiers in first-seen order)
     */
    public function cells(array $rows): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(string) $row['task_id']][(string) ($row['model_tier'] ?? '?')][] = $row;
        }
        ksort($grouped);
        $cells = [];
        foreach ($grouped as $task => $tiers) {
            uksort($tiers, self::compareTiers(...));
            foreach ($tiers as $tier => $list) {
                $cells[$task][$tier] = new CampaignCell($list);
            }
        }
        return $cells;
    }

    /** Haiku before Sonnet before Opus before Fable, then by name, so tables read cheapest-first. */
    private static function compareTiers(string $a, string $b): int
    {
        $rank = static function (string $tier): int {
            foreach (['haiku' => 0, 'sonnet' => 1, 'opus' => 2, 'fable' => 3] as $family => $r) {
                if (str_starts_with($tier, $family)) {
                    return $r;
                }
            }
            return 4;
        };
        return [$rank($a), $a] <=> [$rank($b), $b];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function readJsonl(string $relOrAbs): array
    {
        $path = str_starts_with($relOrAbs, '/') ? $relOrAbs : $this->repoRoot . '/' . $relOrAbs;
        if (!is_file($path)) {
            throw new RuntimeException("results file missing: {$path}");
        }
        $rows = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $row = json_decode($line, true);
            if (is_array($row)) {
                $rows[] = $row;
            }
        }
        return $rows;
    }
}
