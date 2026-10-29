<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Judge;

use LlmDispatch\Runner\Dispatch\ClaudeCli;
use RuntimeException;

final class JudgeClient
{
    private int $calls = 0;
    private float $costUsd = 0.0;
    private int $tokensIn = 0;
    private int $tokensOut = 0;

    public function __construct(
        private readonly ClaudeCli $cli,
        private readonly string $judgeModelId,
        private readonly string $cwd,
    ) {}

    /**
     * @return array<mixed>
     */
    public function judgeJson(string $prompt): array
    {
        $response = $this->cli->dispatch($prompt, $this->judgeModelId, $this->cwd, []);
        $this->account($response->costUsd, $response->inputTokens, $response->outputTokens);
        $decoded = $this->extract($response->resultText);

        if ($decoded !== null) {
            return $decoded;
        }

        // Retry once with the error suffix
        $retryPrompt = $prompt . "\n\nYour previous reply was not valid JSON. Reply with ONLY a JSON object.";
        $retryResponse = $this->cli->dispatch($retryPrompt, $this->judgeModelId, $this->cwd, []);
        $this->account($retryResponse->costUsd, $retryResponse->inputTokens, $retryResponse->outputTokens);
        $decodedRetry = $this->extract($retryResponse->resultText);

        if ($decodedRetry !== null) {
            return $decodedRetry;
        }

        throw new RuntimeException('Judge returned undecodable output');
    }

    /**
     * Running totals since construction. The client is shared across checks
     * and runs, so a caller snapshots before and after its own calls.
     *
     * @return array{calls: int, cost_usd: float, tokens_in: int, tokens_out: int}
     */
    public function usage(): array
    {
        return [
            'calls' => $this->calls,
            'cost_usd' => $this->costUsd,
            'tokens_in' => $this->tokensIn,
            'tokens_out' => $this->tokensOut,
        ];
    }

    /**
     * Difference between a usage() snapshot and now.
     *
     * @param array{calls: int, cost_usd: float, tokens_in: int, tokens_out: int} $before
     * @return array{calls: int, cost_usd: float, tokens_in: int, tokens_out: int}
     */
    public function usageSince(array $before): array
    {
        $now = $this->usage();
        return [
            'calls' => $now['calls'] - $before['calls'],
            'cost_usd' => round($now['cost_usd'] - $before['cost_usd'], 6),
            'tokens_in' => $now['tokens_in'] - $before['tokens_in'],
            'tokens_out' => $now['tokens_out'] - $before['tokens_out'],
        ];
    }

    private function account(float $costUsd, int $tokensIn, int $tokensOut): void
    {
        $this->calls++;
        $this->costUsd += $costUsd;
        $this->tokensIn += $tokensIn;
        $this->tokensOut += $tokensOut;
    }

    /**
     * @return array<mixed>|null
     */
    private function extract(string $text): ?array
    {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end < $start) {
            return null;
        }
        $decoded = json_decode(substr($text, $start, $end - $start + 1), true);
        return is_array($decoded) ? $decoded : null;
    }
}
