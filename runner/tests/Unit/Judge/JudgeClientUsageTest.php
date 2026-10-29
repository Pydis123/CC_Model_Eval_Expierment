<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Judge;

use LlmDispatch\Runner\Dispatch\ClaudeCli;
use LlmDispatch\Runner\Dispatch\ClaudeCliResponse;
use LlmDispatch\Runner\Dispatch\RateLimitInfo;
use LlmDispatch\Runner\Judge\JudgeClient;
use PHPUnit\Framework\TestCase;

final class JudgeClientUsageTest extends TestCase
{
    public function testUsageAccumulatesAcrossCallsIncludingTheJsonRetry(): void
    {
        // First call returns junk, forcing the one retry; second call is valid JSON.
        $cli = $this->cli(['not json', '{"verdict":"real_unseeded"}', '{"verdict":"hallucination"}'], 0.1, 7, 3);
        $judge = new JudgeClient($cli, 'j', '/tmp');

        $this->assertSame(['calls' => 0, 'cost_usd' => 0.0, 'tokens_in' => 0, 'tokens_out' => 0], $judge->usage());

        $judge->judgeJson('p1'); // junk + retry = 2 dispatches
        $before = $judge->usage();
        $this->assertSame(2, $before['calls']);

        $judge->judgeJson('p2');
        $since = $judge->usageSince($before);

        $this->assertSame(1, $since['calls']);
        $this->assertEqualsWithDelta(0.1, $since['cost_usd'], 0.0001);
        $this->assertSame(7, $since['tokens_in']);
        $this->assertSame(3, $since['tokens_out']);
        $this->assertSame(3, $judge->usage()['calls']);
        $this->assertEqualsWithDelta(0.3, $judge->usage()['cost_usd'], 0.0001);
    }

    /** @param list<string> $texts */
    private function cli(array $texts, float $cost, int $in, int $out): ClaudeCli
    {
        return new class($texts, $cost, $in, $out) implements ClaudeCli {
            private int $i = 0;

            /** @param list<string> $texts */
            public function __construct(private array $texts, private float $cost, private int $in, private int $out) {}

            public function dispatch(string $prompt, string $modelId, string $cwd, array $allowedTools, ?string $effort = null): ClaudeCliResponse
            {
                $text = $this->texts[$this->i++] ?? '';
                return new ClaudeCliResponse(
                    isError: false, resultText: $text, modelIdReported: $modelId,
                    inputTokens: $this->in, outputTokens: $this->out, durationMs: 1, stopReason: 'end_turn',
                    costUsd: $this->cost, rateLimit: new RateLimitInfo('ok', null),
                    rawStdout: '', rawStderr: '', exitCode: 0,
                );
            }
        };
    }
}
