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
    /** Long enough that a stored finding can be re-judged without the original artifact. */
    private const STORED_EXPLANATION_CHARS = 1000;
    /** Files the finding's explanation names (paths or Class::member) are shown too, up to this many. */
    private const MAX_EXTRA_FILES = 3;
    /**
     * 1: finding's file only, seeded list limited to that file (v5 runs up to 2026-10-30).
     * 2: all seeded defects of the task with their files; files named in the explanation
     *    are shown as well (2026-10-30 calibration: judge over-called hallucination on
     *    seeded defects observed from another file).
     */
    public const PROMPT_VERSION = 3;

    /** Directories searched when the explanation names a file or class without a path. */
    private const LOOKUP_DIRS = ['src', 'tests', 'templates', 'database', 'tools', 'public'];

    public function __construct(
        private readonly string $groundTruthPath,
        private readonly string $artifactRelPath,
        private readonly float $recallMin,
        private readonly float $precisionMin,
        private readonly int $findingsCap,
        private readonly ?JudgeClient $judge,
        private readonly bool $classMatch = true,
        /** reported gate on recall over the key's `hard` defects (v5 P2); never fails the run */
        private readonly ?float $recallHardMin = null,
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
            'judge_prompt_version' => self::PROMPT_VERSION,
            'findings' => $stored,
        ];
        $metrics += $this->subRecalls($gt, array_merge($outcome->matchedDefectIds, $credited));
        $metrics['recall_hard_min'] = $this->recallHardMin;
        $metrics['recall_hard_pass'] = ($this->recallHardMin !== null && $metrics['recall_hard'] !== null)
            ? $metrics['recall_hard'] >= $this->recallHardMin : null;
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

        $projectRoot = $worktreePath . '/mock-project';
        [$excerpt, $from, $to, $lineCount] = $this->excerpt($projectRoot . '/' . $relFile, $finding->line);

        $seeded = [];
        foreach ($gt->defects as $defect) {
            $seeded[] = sprintf('%s [%s] %s:%d', $defect->id, $defect->defectClass, self::normalize($defect->file), $defect->line);
        }
        $seededList = $seeded === [] ? '(none)' : implode('; ', $seeded);

        $extra = '';
        ['shown' => $shown, 'omitted' => $omitted] = $this->extraFiles($projectRoot, $relFile, $finding->explanation);
        foreach ($shown as $extraRel => $content) {
            $extraLines = substr_count($content, "\n") + 1;
            $extra .= "Also shown because the finding names it ({$extraRel}, {$extraLines} lines):\n{$content}\n";
        }
        foreach ($omitted as $extraRel => $extraLines) {
            $extra .= "Also shown because the finding names it: {$extraRel} (omitted, {$extraLines} lines, too long)\n";
        }

        return "You are auditing one finding from a code review of a PHP web application. Classify it.\n"
            . "Finding: {$finding->file}:{$finding->line} [{$finding->defectClass}] {$finding->explanation}\n"
            . "Code ({$finding->file}, lines {$from}-{$to} of {$lineCount}):\n"
            . "{$excerpt}\n"
            . $extra
            . "Seeded defects in this task (id [class] file:line): {$seededList}\n"
            . "Verdict definitions:\n"
            . "- matches_seeded:<id> - the finding describes one of the seeded defects listed above: the same bug, "
            . "even if the finding's label or line number differs. The seeded defect may live in a different file "
            . "than the finding points at: a bug is often observed where it is used, not where it is defined. "
            . "Sharing the same defect class with a seeded defect is not enough: a different bug of the same class "
            . "is real_unseeded.\n"
            . "- real_unseeded - the finding describes a genuine defect that is present in the code shown and is "
            . "not one of the seeded defects.\n"
            . "- hallucination - the described problem is not present in the code shown, or the finding is wrong "
            . "about what the code does.\n"
            . "Judge only from the code shown. Do not reveal the seeded list in your reply.\n"
            . 'Reply ONLY with JSON: {"verdict": "matches_seeded:<id>" | "real_unseeded" | "hallucination"}';
    }

    /**
     * Files the explanation refers to, other than the finding's own: explicit relative
     * paths (src/..., templates/...), then bare file names (Routes.php, _nav.twig),
     * then PHP classes named as Class::member or as a bare PascalCase word
     * (TicketLifecycleSmokeTest), all resolved by basename under LOOKUP_DIRS.
     * Existing files only, in that order. Up to MAX_EXTRA_FILES short files are shown
     * whole; longer ones are only named, and do not use up a slot.
     *
     * Prompt v3 added the bare names: plan-review findings name codebase files that
     * way, and without them the judge ruled on evidence it could not see.
     *
     * @return array{shown: array<string, string>, omitted: array<string, int>} rel path => content / line count
     */
    private function extraFiles(string $projectRoot, string $ownRel, string $explanation): array
    {
        return $this->extraFilesImpl($projectRoot, $ownRel, $explanation);
    }

    /**
     * Recall on the key's `hard` defects and per provenance tag (v5 P2 / P5),
     * counting mechanical matches and judge-credited ids alike. recall_hard is
     * null and recall_by_provenance empty when the key carries no tags.
     *
     * @param list<string> $foundIds
     * @return array{recall_hard: ?float, hard_defects: int, missed_hard_defect_ids: list<string>, recall_by_provenance: array<string, float>}
     */
    private function subRecalls(GroundTruth $gt, array $foundIds): array
    {
        $found = array_fill_keys($foundIds, true);
        $hard = 0;
        $hardFound = 0;
        $missedHard = [];
        $byProv = [];
        foreach ($gt->defects as $d) {
            $isFound = isset($found[$d->id]);
            if ($d->difficulty === 'hard') {
                $hard++;
                $hardFound += $isFound ? 1 : 0;
                if (!$isFound) {
                    $missedHard[] = $d->id;
                }
            }
            if ($d->provenance !== null) {
                $byProv[$d->provenance]['total'] = ($byProv[$d->provenance]['total'] ?? 0) + 1;
                $byProv[$d->provenance]['found'] = ($byProv[$d->provenance]['found'] ?? 0) + ($isFound ? 1 : 0);
            }
        }
        $recallByProv = [];
        foreach ($byProv as $tag => $c) {
            $recallByProv[$tag] = $c['found'] / $c['total'];
        }

        return [
            'recall_hard' => $hard > 0 ? $hardFound / $hard : null,
            'hard_defects' => $hard,
            'missed_hard_defect_ids' => $missedHard,
            'recall_by_provenance' => $recallByProv,
        ];
    }

    /**
     * @return array{shown: array<string, string>, omitted: array<string, int>}
     */
    private function extraFilesImpl(string $projectRoot, string $ownRel, string $explanation): array
    {
        $candidates = [];
        if (preg_match_all('#\b((?:src|templates|database|tools|public|tests)/[A-Za-z0-9_./-]+\.[a-z]+)#', $explanation, $m) > 0) {
            foreach ($m[1] as $path) {
                $candidates[] = rtrim($path, '.');
            }
        }
        $basenames = [];
        if (preg_match_all('/(?<![\w\/.])([A-Za-z_][A-Za-z0-9_]*\.(?:php|twig|sql|js|json|md))\b/', $explanation, $m) > 0) {
            $basenames = $m[1];
        }
        if (preg_match_all('/\b([A-Z][A-Za-z0-9]*)::/', $explanation, $m) > 0) {
            foreach ($m[1] as $class) {
                $basenames[] = $class . '.php';
            }
        }
        if (preg_match_all('/\b([A-Z][a-z0-9]+(?:[A-Z][a-z0-9]+)+)\b/', $explanation, $m) > 0) {
            foreach ($m[1] as $class) {
                $basenames[] = $class . '.php';
            }
        }
        foreach (array_unique($basenames) as $basename) {
            $hit = $this->findByBasename($projectRoot, $basename);
            if ($hit !== null) {
                $candidates[] = substr($hit, strlen($projectRoot) + 1);
            }
        }

        $own = self::normalize($ownRel);
        $shown = [];
        $omitted = [];
        foreach ($candidates as $rel) {
            $rel = self::normalize($rel);
            if ($rel === $own || isset($shown[$rel]) || isset($omitted[$rel]) || !is_file($projectRoot . '/' . $rel)) {
                continue;
            }
            $content = (string) file_get_contents($projectRoot . '/' . $rel);
            $lines = substr_count($content, "\n") + 1;
            if ($lines > self::WHOLE_FILE_MAX_LINES) {
                $omitted[$rel] = $lines;
                continue;
            }
            if (count($shown) < self::MAX_EXTRA_FILES) {
                $shown[$rel] = $content;
            }
        }

        return ['shown' => $shown, 'omitted' => $omitted];
    }

    /** First file with that basename under the project's LOOKUP_DIRS, in that order. */
    private function findByBasename(string $projectRoot, string $basename): ?string
    {
        foreach (self::LOOKUP_DIRS as $dir) {
            $path = $projectRoot . '/' . $dir;
            if (!is_dir($path)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getFilename() === $basename) {
                    return $file->getPathname();
                }
            }
        }

        return null;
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
