<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Evaluator\Findings;

/**
 * Union of several runs' finding lists (v5 P6 ensemble): two findings are the
 * same when they name the same file (mock-project/ prefix ignored) within a
 * line window, whatever defect class they carry. The first run's wording and
 * line are kept; `sources` counts how many runs reported the spot.
 */
final class FindingsMerger
{
    public function __construct(private readonly int $lineWindow = 15) {}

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
                    if ($m['_file'] === $file && abs($m['line'] - $line) <= $this->lineWindow) {
                        $hit = $i;
                        break;
                    }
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
