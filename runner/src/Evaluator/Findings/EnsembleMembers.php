<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Evaluator\Findings;

use InvalidArgumentException;

/**
 * A union across tiers for runner/bin/ensemble-score: one run from each
 * named member, e.g. one Claude run and one run of another model family.
 * Naming the same tier twice gives the same-family control at the same k.
 */
final class EnsembleMembers
{
    /**
     * `<tier>[@<results file>],<tier>[@<results file>],…`; a member without a
     * file is looked up in every file given with --results.
     *
     * @return list<array{tier: string, file: ?string}>
     */
    public static function parse(string $spec): array
    {
        $members = [];
        foreach (array_filter(array_map('trim', explode(',', $spec))) as $part) {
            [$tier, $file] = array_pad(explode('@', $part, 2), 2, null);
            $members[] = ['tier' => $tier, 'file' => $file];
        }
        if (count($members) < 2) {
            throw new InvalidArgumentException('--members needs at least two tiers, got: ' . $spec);
        }
        return $members;
    }

    /**
     * Every way to take one run from each member, as run indexes per member,
     * in lexicographic order. Consecutive members of the same tier draw from
     * the same runs, so there the index must increase: no run is paired with
     * itself and no pair is listed twice.
     *
     * @param list<array{tier: string, runs: int}> $members
     * @return list<list<int>>
     */
    public static function combinations(array $members): array
    {
        $combos = [[]];
        foreach ($members as $position => $member) {
            $sameAsPrevious = $position > 0 && $members[$position - 1]['tier'] === $member['tier'];
            $next = [];
            foreach ($combos as $combo) {
                for ($i = $sameAsPrevious ? end($combo) + 1 : 0; $i < $member['runs']; $i++) {
                    $next[] = [...$combo, $i];
                }
            }
            $combos = $next;
        }
        return $combos;
    }
}
