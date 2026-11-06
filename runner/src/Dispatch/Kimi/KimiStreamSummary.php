<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Dispatch\Kimi;

final class KimiStreamSummary
{
    public function __construct(
        public readonly string $resultText,
        public readonly string $model,
        public readonly int $tokensIn,
        public readonly int $tokensOut,
        public readonly int $assistantMessages,
        public readonly int $toolCalls,
        public readonly int $unparsedLines,
    ) {}
}
