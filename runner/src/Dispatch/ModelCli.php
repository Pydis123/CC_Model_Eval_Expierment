<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Dispatch;

interface ModelCli
{
    /**
     * @param list<string> $allowedTools
     */
    public function dispatch(
        string $prompt,
        string $modelId,
        string $cwd,
        array $allowedTools,
        ?string $effort = null,
    ): ModelResponse;
}
