<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Evaluator\Findings;

/**
 * Union of several runs' finding lists (v5 P6 ensemble): two findings are the
 * same when they name the same file (mock-project/ prefix ignored) within a
 * line window and, by default, carry the same defect class. The first run's
 * wording and line are kept; `sources` counts how many runs reported the spot.
 *
 * The class requirement exists because seeded defects cluster: on 103 two
 * different defects sit 12 lines apart in one controller, and a class-blind
 * ±15 merge folded them into one finding, so the union scored *below* a single
 * run (first ensemble pass, 2026-10-30). Duplicates that survive because a run
 * labelled the same bug differently are caught by the judge as `duplicate`.
 */
final class FindingsMerger
{
    public function __construct(
        private readonly int $lineWindow = 15,
        private readonly bool $requireSameClass = true,
    ) {}

    public function rule(): string
    {
        return sprintf('file+%sline±%d', $this->requireSameClass ? 'class+' : '', $this->lineWindow);
    }

    /**
     * @param list<list<array{file: string, line: int, defect_class: string, explanation: string}>> $runs
     * @return list<array{file: string, line: int, defect_class: string, explanation: string, sources: int}>
     */
    public function merge(array $runs): array
    {
        $merged = [];
        foreach ($runs as $findings) {
            foreach ($findings as $f) {
                $file = self::normalize((string) $f['file']);
                $line = (int) $f['line'];
                $hit = null;
                foreach ($merged as $i => $m) {
                    if ($m['_file'] !== $file || abs($m['line'] - $line) > $this->lineWindow) {
                        continue;
                    }
                    if ($this->requireSameClass && $m['defect_class'] !== (string) $f['defect_class']) {
                        continue;
                    }
                    $hit = $i;
                    break;
                }
                if ($hit !== null) {
                    $merged[$hit]['sources']++;
                    continue;
                }
                $merged[] = [
                    'file' => (string) $f['file'],
                    'line' => $line,
                    'defect_class' => (string) $f['defect_class'],
                    'explanation' => (string) $f['explanation'],
                    'sources' => 1,
                    '_file' => $file,
                ];
            }
        }
        foreach ($merged as &$m) {
            unset($m['_file']);
        }
        unset($m);

        return $merged;
    }

    private static function normalize(string $file): string
    {
        return str_starts_with($file, 'mock-project/') ? substr($file, strlen('mock-project/')) : $file;
    }
}
