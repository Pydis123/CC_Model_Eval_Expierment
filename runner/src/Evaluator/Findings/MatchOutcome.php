<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Evaluator\Findings;

final class MatchOutcome
{
    /**
     * @param list<Finding> $unmatched
     * @param list<string> $missedDefectIds
     * @param list<string> $matchedDefectIds
     * @param list<array{status: string, defect_id: ?string}> $findingStatuses
     *        One entry per input finding, in input order: status is
     *        'matched' | 'duplicate' | 'unmatched'; defect_id is set for the
     *        first two. Lets the per-run finding list be stored verbatim.
     */
    public function __construct(
        public readonly int $truePositives,
        public readonly int $duplicates,
        public readonly array $unmatched,
        public readonly array $missedDefectIds,
        public readonly array $matchedDefectIds,
        public readonly array $findingStatuses = [],
    ) {}

    public function recall(int $totalDefects): float
    {
        return $totalDefects > 0 ? $this->truePositives / $totalDefects : 0.0;
    }
}
