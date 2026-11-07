<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Dispatch\Ollama;

use LlmDispatch\Runner\Dispatch\ModelCli;
use LlmDispatch\Runner\Dispatch\ModelResponse;
use LlmDispatch\Runner\Dispatch\RateLimitInfo;
use LlmDispatch\Runner\Support\ProcessExecutor;
use RuntimeException;

/**
 * Serves a tier with a local Ollama model. A model in Ollama is not an agent,
 * so this adapter is its harness: it sends the task prompt unchanged, offers
 * the ReviewToolbox tools, runs the calls the model makes and feeds the
 * results back until the model answers without a tool call.
 *
 * What a run measures is the model together with this loop, as a Claude run
 * measures the model together with the Claude CLI. NAME and VERSION are
 * written to every result row; any change to the preamble, the reminder, the
 * tools or the context policy is a new VERSION.
 *
 * The pinned model id is `<tag>` or `<tag>@<digest prefix>`. Ollama tags can
 * be re-pulled to different weights, so with a digest the installed model is
 * checked before the first call and a mismatch is an error, not a run.
 */
final class OllamaToolLoopCli implements ModelCli
{
    public const NAME = 'runner-tool-loop';
    /**
     * 2 (2026-11-06, after the first pilot): write_file stores content passed
     * as a JSON document as JSON; version 1 cast it to a string and wrote
     * "Array".
     * 3 (2026-11-07, after the second pilot): write_file refuses a .json
     * output file whose content does not parse, with the parser's message, and
     * its description says the document may be passed as an object; versions
     * 1 and 2 wrote the file and answered "wrote …" whatever it held.
     */
    public const VERSION = 3;

    public const PREAMBLE = <<<'TEXT'
        You are a software engineer working in a project directory. You cannot run shell commands; you work only through these tools:
        - list_files: list a directory of the project.
        - read_file: read a file with line numbers.
        - search: search file contents with a regular expression.
        - git_diff: show `git diff` for a ref or a range of the project repository, for example baseline..review-target.
        - write_file: create an output file the task asks for.
        All paths are relative to the project root, which is your working directory. Work in a loop: call tools as often as you need and read the code before you draw conclusions. When the task is complete and every file it asks for has been written, reply with a short plain-text summary and no tool call.
        TEXT;

    public const REMINDER = 'No output file has been written yet. If the task asks for one, write it now with write_file, then reply with a short summary.';

    /**
     * The project's instruction file, loaded into the conversation as an agent
     * CLI loads it (the Claude CLI reads CLAUDE.md of its working directory),
     * so the model starts from the same project context.
     */
    private const PROJECT_INSTRUCTION_FILE = 'CLAUDE.md';

    public const DROPPED_RESULT = '[earlier tool result removed to save context; call the tool again if you need it]';

    /** Stop starting model calls this long before the deadline, so the run ends under the ceiling. */
    private const DEADLINE_RESERVE_SECONDS = 30;
    private const DEFAULT_CALL_TIMEOUT_SECONDS = 1800;
    /** Drop old tool results above this share of the context, down to the lower share. */
    private const CONTEXT_HIGH_WATER = 0.8;
    private const CONTEXT_LOW_WATER = 0.6;
    /**
     * Characters per token, chosen to err on the safe side each way: few when
     * estimating what the conversation occupies, many when estimating what
     * dropping a result frees.
     */
    private const CHARS_PER_TOKEN_OCCUPIED = 3;
    private const CHARS_PER_TOKEN_FREED = 4;
    private const DIGEST_PREFIX_LENGTH = 12;

    /**
     * @param ?int $deadlineSeconds wall-clock budget of one dispatch; null is unlimited
     * @param callable(): float $clock seconds, monotonic
     * @param list<string> $writablePaths the output files a run may write
     */
    public function __construct(
        private readonly OllamaClient $client,
        private readonly ProcessExecutor $executor,
        private readonly int $numCtx,
        private readonly int $maxSteps,
        private readonly ?int $deadlineSeconds,
        private $clock,
        private readonly array $writablePaths = ['findings.json'],
    ) {}

    public function dispatch(
        string $prompt,
        string $modelId,
        string $cwd,
        array $allowedTools,
        ?string $effort = null,
    ): ModelResponse {
        $startedAt = ($this->clock)();
        [$name, $pinnedDigest] = array_pad(explode('@', $modelId, 2), 2, null);

        try {
            $digest = $this->client->modelDigest((string) $name);
        } catch (RuntimeException $e) {
            return $this->response(true, $e->getMessage(), (string) $name, $startedAt, 'error');
        }
        if ($digest === null) {
            return $this->response(true, 'Ollama model is not installed: ' . $name, (string) $name, $startedAt, 'error');
        }
        $reported = $pinnedDigest === null ? (string) $name : $name . '@' . substr($digest, 0, self::DIGEST_PREFIX_LENGTH);
        if ($pinnedDigest !== null && !str_starts_with($digest, $pinnedDigest)) {
            return $this->response(true, sprintf('Ollama model %s has digest %s, pinned %s', $name, $digest, $pinnedDigest), $reported, $startedAt, 'error');
        }

        $toolbox = new ReviewToolbox($cwd, $this->executor, $this->writablePaths);
        $instructions = @file_get_contents($cwd . '/' . self::PROJECT_INSTRUCTION_FILE);
        $messages = [
            ['role' => 'system', 'content' => self::PREAMBLE],
            ...($instructions === false ? [] : [['role' => 'system', 'content' => 'Project instructions (' . self::PROJECT_INSTRUCTION_FILE . "):\n\n" . $instructions]]),
            ['role' => 'user', 'content' => $prompt],
        ];
        $transcript = [];
        $tokensIn = 0;
        $tokensOut = 0;
        $toolCalls = [];
        $toolErrors = 0;
        $peakPromptTokens = 0;
        $repliesCutByLength = 0;
        $evictions = 0;
        $reminders = 0;
        $steps = 0;
        $resultText = '';
        $stop = 'max_steps';

        while ($steps < $this->maxSteps) {
            $timeout = self::DEFAULT_CALL_TIMEOUT_SECONDS;
            if ($this->deadlineSeconds !== null) {
                $timeout = (int) floor($this->deadlineSeconds - self::DEADLINE_RESERVE_SECONDS - (($this->clock)() - $startedAt));
                if ($timeout <= 0) {
                    $stop = 'deadline';
                    break;
                }
            }

            try {
                $reply = $this->client->chat([
                    'model' => $name,
                    'messages' => $messages,
                    'tools' => $toolbox->definitions(),
                    'stream' => false,
                    'options' => ['num_ctx' => $this->numCtx],
                ], $timeout);
            } catch (OllamaTimeoutException) {
                $stop = 'deadline';
                break;
            } catch (RuntimeException $e) {
                return $this->response(true, $e->getMessage(), $reported, $startedAt, 'error', $tokensIn, $tokensOut, $transcript);
            }
            $steps++;

            $promptTokens = (int) ($reply['prompt_eval_count'] ?? 0);
            $outputTokens = (int) ($reply['eval_count'] ?? 0);
            $tokensIn += $promptTokens;
            $tokensOut += $outputTokens;
            $peakPromptTokens = max($peakPromptTokens, $promptTokens);
            $repliesCutByLength += ($reply['done_reason'] ?? '') === 'length' ? 1 : 0;

            /** @var array<string, mixed> $message */
            $message = (array) ($reply['message'] ?? []);
            $messages[] = $message;
            $resultText = (string) ($message['content'] ?? '');
            $transcript[] = ['type' => 'assistant', 'content' => $resultText];
            $firstResultOfStep = count($messages);

            $calls = (array) ($message['tool_calls'] ?? []);
            if ($calls === []) {
                if (!$toolbox->hasWrittenOutput() && $reminders === 0) {
                    $reminders++;
                    $messages[] = ['role' => 'user', 'content' => self::REMINDER];
                    continue;
                }
                $stop = 'end_turn';
                break;
            }

            foreach ($calls as $call) {
                $tool = (string) ($call['function']['name'] ?? '');
                $arguments = $call['function']['arguments'] ?? [];
                if (is_string($arguments)) {
                    $arguments = json_decode($arguments, true);
                }
                $arguments = is_array($arguments) ? $arguments : [];

                $result = $toolbox->call($tool, $arguments);
                $toolCalls[$tool] = ($toolCalls[$tool] ?? 0) + 1;
                $toolErrors += str_starts_with($result, 'ERROR:') ? 1 : 0;
                $messages[] = ['role' => 'tool', 'tool_name' => $tool, 'content' => $result];
                $transcript[] = ['type' => 'tool_call', 'name' => $tool, 'arguments' => $arguments];
            }

            // Ollama silently truncates a prompt that outgrows num_ctx, so make room before that happens.
            // The reported count can cover only the tokens evaluated after a prompt-cache hit, so it is
            // taken together with an estimate from the conversation's size.
            $used = max(
                $promptTokens + $outputTokens,
                array_sum(array_map(static fn(array $m): int => strlen((string) ($m['content'] ?? '')), $messages)) / self::CHARS_PER_TOKEN_OCCUPIED,
            );
            if ($used > self::CONTEXT_HIGH_WATER * $this->numCtx) {
                $toFree = $used - self::CONTEXT_LOW_WATER * $this->numCtx;
                for ($i = 0; $i < $firstResultOfStep && $toFree > 0; $i++) {
                    if (($messages[$i]['role'] ?? '') !== 'tool' || $messages[$i]['content'] === self::DROPPED_RESULT) {
                        continue;
                    }
                    $freed = strlen((string) $messages[$i]['content']) / self::CHARS_PER_TOKEN_FREED;
                    $toFree -= $freed;
                    $used -= $freed;
                    $messages[$i]['content'] = self::DROPPED_RESULT;
                    $evictions++;
                }
                if ($used >= $this->numCtx) {
                    $stop = 'context_exhausted';
                    break;
                }
            }
        }

        return $this->response(false, $resultText, $reported, $startedAt, $stop, $tokensIn, $tokensOut, $transcript, [
            'name' => self::NAME,
            'version' => self::VERSION,
            'steps' => $steps,
            'tool_calls' => $toolCalls,
            'tool_errors' => $toolErrors,
            'num_ctx' => $this->numCtx,
            'peak_prompt_tokens' => $peakPromptTokens,
            'context_evictions' => $evictions,
            'reminders' => $reminders,
            'wrote_output' => $toolbox->hasWrittenOutput(),
            'structured_writes' => $toolbox->structuredWrites(),
            'rejected_writes' => $toolbox->rejectedWrites(),
            'output_valid_json' => $this->outputIsValidJson($cwd),
            // Recorded since 2026-11-06 (after the second pilot); nothing the model sees depends on it.
            'replies_cut_by_length' => $repliesCutByLength,
            'stop' => $stop,
            'deadline_hit' => $stop === 'deadline',
            'project_instructions' => $instructions === false ? null : self::PROJECT_INSTRUCTION_FILE,
            'digest' => $digest,
        ]);
    }

    /**
     * Whether every JSON output file the run left behind parses; null when it
     * left none. An evaluator that finds the file unusable cannot say why, and
     * the export is gone by then, so the row keeps this much.
     */
    private function outputIsValidJson(string $cwd): ?bool
    {
        $valid = null;
        foreach ($this->writablePaths as $path) {
            $content = str_ends_with($path, '.json') ? @file_get_contents($cwd . '/' . $path) : false;
            if ($content !== false) {
                $valid = ($valid ?? true) && json_validate($content);
            }
        }
        return $valid;
    }

    /**
     * @param list<array<string, mixed>> $transcript
     * @param array<string, mixed> $harness
     */
    private function response(
        bool $isError,
        string $resultText,
        string $modelIdReported,
        float $startedAt,
        string $stopReason,
        int $tokensIn = 0,
        int $tokensOut = 0,
        array $transcript = [],
        array $harness = [],
    ): ModelResponse {
        return new ModelResponse(
            isError: $isError,
            resultText: $resultText,
            modelIdReported: $modelIdReported,
            inputTokens: $tokensIn,
            outputTokens: $tokensOut,
            durationMs: (int) round((($this->clock)() - $startedAt) * 1000),
            stopReason: $stopReason,
            costUsd: 0.0,
            rateLimit: new RateLimitInfo('allowed', null),
            rawStdout: implode('', array_map(
                static fn(array $event): string => json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
                $transcript,
            )),
            rawStderr: '',
            exitCode: $isError ? 1 : 0,
            harness: $harness,
        );
    }
}
