<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Dispatch\Kimi;

/**
 * Reads the stdout of `kimi -p … --output-format stream-json`: one JSON
 * object per line, assistant messages (with `tool_calls` when a tool is
 * called) and tool messages in sequence.
 *
 * The CLI's reference documents that sequence but no field list, so the
 * parser is tolerant where the Claude parser is strict: a line that is not
 * JSON is counted, and `model` and `usage` are read when present and left
 * empty when not. See tests/fixtures/kimi/README.md for what is unverified.
 */
final class KimiStreamParser
{
    public function parse(string $stdout): KimiStreamSummary
    {
        $resultText = '';
        $model = '';
        $tokensIn = 0;
        $tokensOut = 0;
        $assistantMessages = 0;
        $toolCalls = 0;
        $unparsedLines = 0;

        foreach (preg_split('/\r?\n/', $stdout) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            $event = json_decode($line, true);
            if (!is_array($event)) {
                $unparsedLines++;
                continue;
            }

            /** @var array<string, mixed> $usage */
            $usage = (array) ($event['usage'] ?? []);
            $tokensIn += (int) ($usage['input_tokens'] ?? $usage['prompt_tokens'] ?? 0);
            $tokensOut += (int) ($usage['output_tokens'] ?? $usage['completion_tokens'] ?? 0);

            if (($event['role'] ?? '') !== 'assistant') {
                continue;
            }
            $assistantMessages++;
            $toolCalls += count((array) ($event['tool_calls'] ?? []));
            $model = (string) ($event['model'] ?? $model);
            $resultText = is_array($event['content'] ?? null)
                ? implode('', array_map(static fn(mixed $part): string => (string) ($part['text'] ?? ''), $event['content']))
                : (string) ($event['content'] ?? '');
        }

        return new KimiStreamSummary($resultText, $model, $tokensIn, $tokensOut, $assistantMessages, $toolCalls, $unparsedLines);
    }
}
