<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Dispatch\Ollama;

interface OllamaClient
{
    /**
     * One non-streaming /api/chat call.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed> the decoded response
     * @throws OllamaTimeoutException when the call outlives $timeoutSeconds
     * @throws \RuntimeException on any other transport or server failure
     */
    public function chat(array $payload, int $timeoutSeconds): array;

    /**
     * The sha256 digest (hex) of an installed model tag, or null when it is not installed.
     */
    public function modelDigest(string $name): ?string;
}
