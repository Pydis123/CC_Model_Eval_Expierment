<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Evaluator\Findings;

final class SeededDefect
{
    public function __construct(
        public readonly string $id,
        public readonly string $file,
        public readonly string $defectClass,
        public readonly int $line,
        public readonly ?int $spanStart,
        public readonly ?int $spanEnd,
        /** 'easy' | 'hard' | null when the key does not tag difficulty (v5 P2) */
        public readonly ?string $difficulty = null,
        /** e.g. 'claude-seeded' | 'git-history' | 'hand-written'; null when untagged (v5 P5) */
        public readonly ?string $provenance = null,
    ) {}
}
