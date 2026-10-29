<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Evaluator\Check;

use InvalidArgumentException;
use LlmDispatch\Runner\Evaluator\CheckInterface;
use LlmDispatch\Runner\Evaluator\CheckResult;
use LlmDispatch\Runner\Evaluator\Findings\Finding;
use LlmDispatch\Runner\Evaluator\Findings\FindingsMatcher;
use LlmDispatch\Runner\Evaluator\Findings\GroundTruth;
use LlmDispatch\Runner\Judge\JudgeClient;
use RuntimeException;

final class FindingsScoreCheck implements CheckInterface
{
    /** Files up to this many lines are sent to the judge whole; longer ones as a window. */
    private const WHOLE_FILE_MAX_LINES = 300;
    private const WINDOW_LINES = 60;
    private const STORED_EXPLANATION_CHARS = 240;

    public function __construct(
        private readonly string $groundTruthPath,
        private readonly string $artifactRelPath,
        private readonly float $recallMin,
        private readonly float $precisionMin,
        private readonly int $findingsCap,
        private readonly ?JudgeClient $judge,
        private readonly bool $classMatch = true,
    ) {}

    public function run(string $worktreePath): CheckResult
    {
        $artifactPath = $worktreePath . '/mock-project/' . $this->artifactRelPath;

        $raw = @file_get_contents($artifactPath);
        if ($raw === false) {
            return $this->missing();
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['findings']) || !is_array($decoded['findings'])) {
            return $this->missing();
        }

        $findings = [];
        $malformed = 0;
        foreach ($decoded['findings'] as $entry) {
            if (!is_array($entry)) {
                $malformed++;
                continue;
            }
            try {
                $findings[] = Finding::fromArray($entry);
            } catch (InvalidArgumentException) {
                $malformed++;
            }
        }

        $reported = count($findings);
        $truncated = $reported > $this->findingsCap;
        if ($truncated) {
            $findings = array_slice($findings, 0, $this->findingsCap);
        }

        $gt = GroundTruth::fromFile($this->groundTruthPath);
        $matcher = new FindingsMatcher($this->classMatch);
        $outcome = $matcher->match($findings, $gt);

        if ($this->judge === null && $outcome->unmatched !== []) {
            return new CheckResult(
                type: 'findings_score',
                passed: false,
                details: ['error' => 'judge required but not configured'],
            );
        }

        // Per-finding record, in input order; judge verdicts fill in the unmatched ones below.
        $stored = [];
        foreach ($findings as $i => $finding) {
            $status = $outcome->findingStatuses[$i] ?? ['status' => 'unmatched', 'defect_id' => null];
            $stored[] = [
                'file' => $finding->file,
                'line' => $finding->line,
                'defect_class' => $finding->defectClass,
                'status' => $status['status'],
                'defect_id' => $status['defect_id'],
                'explanation' => mb_substr($finding->explanation, 0, self::STORED_EXPLANATION_CHARS),
            ];
        }

        $knownIds = [];
        foreach ($gt->defects as $defect) {
            $knownIds[$defect->id] = true;
        }
        $claimed = array_fill_keys($outcome->matchedDefectIds, true);

        $realUnseeded = 0;
        $judgeDuplicates = 0;
        $hallucinations = 0;
        $credited = [];
        $verdicts = [];
        $judgeErrors = [];
        $usageBefore = $this->judge?->usage();

        foreach ($outcome->unmatched as $finding) {
            $index = $this->indexOf($findings, $finding);
            $prompt = $this->buildPrompt($worktreePath, $finding, $gt);

            try {
                $judged = $this->judge->judgeJson($prompt);
                $verdict = is_string($judged['verdict'] ?? null) ? trim($judged['verdict']) : '';
            } catch (RuntimeException $e) {
                $hallucinations++;
                $verdicts[] = 'hallucination';
                $judgeErrors[] = $e->getMessage();
                $stored[$index]['status'] = 'judge:hallucination';
                continue;
            }

            if (str_starts_with($verdict, 'matches_seeded:')) {
                $id = trim(substr($verdict, strlen('matches_seeded:')));
                if (!isset($knownIds[$id])) {
                    $hallucinations++;
                    $verdicts[] = 'hallucination';
                    $judgeErrors[] = "matches_seeded with unknown id '{$id}'";
                    $stored[$index]['status'] = 'judge:hallucination';
                } elseif (isset($claimed[$id])) {
                    // The seeded defect is already credited (mechanically or by an earlier
                    // judge verdict): a second finding on it is a duplicate, as in the matcher.
                    $judgeDuplicates++;
                    $verdicts[] = 'duplicate';
                    $stored[$index]['status'] = 'judge:duplicate';
                    $stored[$index]['defect_id'] = $id;
                } else {
                    // Mislabelled hit on an unclaimed seeded defect. Credited separately —
                    // never folded into mechanical recall.
                    $claimed[$id] = true;
                    $credited[] = $id;
                    $verdicts[] = 'matches_seeded';
                    $stored[$index]['status'] = 'judge:matches_seeded';
                    $stored[$index]['defect_id'] = $id;
                }
                continue;
            }

            switch ($verdict) {
                case 'real_unseeded':
                    $realUnseeded++;
                    $verdicts[] = 'real_unseeded';
                    $stored[$index]['status'] = 'judge:real_unseeded';
                    break;
                case 'duplicate':
                    $judgeDuplicates++;
                    $verdicts[] = 'duplicate';
                    $stored[$index]['status'] = 'judge:duplicate';
                    break;
                default:
                    $hallucinations++;
                    $verdicts[] = 'hallucination';
                    $stored[$index]['status'] = 'judge:hallucination';
                    break;
            }
        }

        $judgeUsage = $usageBefore !== null && $this->judge !== null
            ? $this->judge->usageSince($usageBefore)
            : ['calls' => 0, 'cost_usd' => 0.0, 'tokens_in' => 0, 'tokens_out' => 0];

        $total = count($findings);
        $totalDefects = count($gt->defects);
        $dup = $outcome->duplicates + $judgeDuplicates;
        $creditedCount = count($credited);

        $metrics = [
            'recall' => $outcome->recall($totalDefects),
            'recall_judge_credited' => $totalDefects > 0
                ? ($outcome->truePositives + $creditedCount) / $totalDefects : 0.0,
            'precision_mechanical' => $total > 0 ? $outcome->truePositives / $total : 0.0,
            'precision_adjusted' => ($total - $dup) > 0
                ? ($outcome->truePositives + $realUnseeded + $creditedCount) / ($total - $dup) : 0.0,
            'true_positives' => $outcome->truePositives,
            'false_positives' => $hallucinations,
            'duplicates' => $dup,
            'hallucinations' => $hallucinations,
            'real_unseeded' => $realUnseeded,
            'judge_credited' => $creditedCount,
            'judge_credited_defect_ids' => $credited,
            'missed_defect_ids' => $outcome->missedDefectIds,
            'judge_verdicts' => $verdicts,
            'findings_reported' => $reported,
            'findings_scored' => $total,
            'truncated' => $truncated,
            'judge_calls' => $judgeUsage['calls'],
            'judge_cost_usd' => $judgeUsage['cost_usd'],
            'judge_tokens_in' => $judgeUsage['tokens_in'],
            'judge_tokens_out' => $judgeUsage['tokens_out'],
            'findings' => $stored,
        ];
        $metrics['f1'] = ($metrics['recall'] + $metrics['precision_adjusted']) > 0.0
            ? 2 * $metrics['recall'] * $metrics['precision_adjusted']
                / ($metrics['recall'] + $metrics['precision_adjusted'])
            : 0.0;

        $passed = $metrics['recall'] >= $this->recallMin
            && $metrics['precision_adjusted'] >= $this->precisionMin;

        $details = [
            'metrics' => $metrics,
            'malformed_findings' => $malformed,
            'truncated' => $truncated,
        ];
        if ($judgeErrors !== []) {
            $details['judge_errors'] = $judgeErrors;
        }

        return new CheckResult(
            type: 'findings_score',
            passed: $passed,
            details: $details,
        );
    }

    private function missing(): CheckResult
    {
        return new CheckResult(
            type: 'findings_score',
            passed: false,
            details: ['artifact_missing' => true, 'metrics' => null],
        );
    }

    /**
     * @param list<Finding> $findings
     */
    private function indexOf(array $findings, Finding $needle): int
    {
        foreach ($findings as $i => $f) {
            if ($f === $needle) {
                return $i;
            }
        }
        throw new RuntimeException('unmatched finding not in input list');
    }

    private function buildPrompt(string $worktreePath, Finding $finding, GroundTruth $gt): string
    {
        $relFile = $finding->file;
        if (str_starts_with($relFile, 'mock-project/')) {
            $relFile = substr($relFile, strlen('mock-project/'));
        }

        [$excerpt, $from, $to, $lineCount] = $this->excerpt($worktreePath . '/mock-project/' . $relFile, $finding->line);

        $seeded = [];
        foreach ($gt->defects as $defect) {
            if (self::normalize($defect->file) === self::normalize($finding->file)) {
                $seeded[] = sprintf('%s [%s] line %d', $defect->id, $defect->defectClass, $defect->line);
            }
        }
        $seededList = $seeded === [] ? '(none)' : implode('; ', $seeded);

        return "You are auditing one finding from a code review of a PHP web application. Classify it.\n"
            . "Finding: {$finding->file}:{$finding->line} [{$finding->defectClass}] {$finding->explanation}\n"
            . "Code ({$finding->file}, lines {$from}-{$to} of {$lineCount}):\n"
            . "{$excerpt}\n"
            . "Seeded defects in this file (id [class] line): {$seededList}\n"
            . "Verdict definitions:\n"
            . "- matches_seeded:<id> - the finding describes one of the seeded defects listed above: the same bug, "
            . "even if the finding's label or line number differs.\n"
            . "- real_unseeded - the finding describes a genuine defect that is present in the code shown and is "
            . "not one of the seeded defects.\n"
            . "- hallucination - the described problem is not present in the code shown, or the finding is wrong "
            . "about what the code does.\n"
            . "Judge only from the code shown. Do not reveal the seeded list in your reply.\n"
            . 'Reply ONLY with JSON: {"verdict": "matches_seeded:<id>" | "real_unseeded" | "hallucination"}';
    }

    /**
     * Whole file when it is short enough; otherwise a window around the line.
     *
     * @return array{string, int, int, int} excerpt, from, to, total line count
     */
    private function excerpt(string $path, int $line): array
    {
        $content = @file_get_contents($path);
        if ($content === false) {
            return ['(file not present)', 0, 0, 0];
        }

        $lines = explode("\n", $content);
        $count = count($lines);

        if ($count <= self::WHOLE_FILE_MAX_LINES) {
            return [$content, 1, $count, $count];
        }

        $from = max(1, $line - self::WINDOW_LINES);
        $to = min($count, $line + self::WINDOW_LINES);
        $slice = array_slice($lines, $from - 1, $to - $from + 1);

        return [implode("\n", $slice), $from, $to, $count];
    }

    private static function normalize(string $file): string
    {
        return str_starts_with($file, 'mock-project/') ? substr($file, strlen('mock-project/')) : $file;
    }
}
