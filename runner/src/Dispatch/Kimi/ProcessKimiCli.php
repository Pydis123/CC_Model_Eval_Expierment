<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Dispatch\Kimi;

use LlmDispatch\Runner\Dispatch\ModelCli;
use LlmDispatch\Runner\Dispatch\ModelResponse;
use LlmDispatch\Runner\Dispatch\RateLimitInfo;
use LlmDispatch\Runner\Dispatch\Sandbox\SeatbeltSandbox;
use LlmDispatch\Runner\Support\ProcessExecutor;

/**
 * Serves a tier with the official Kimi Code CLI under the operator's own
 * login: `kimi -p <prompt> --output-format stream-json -m <model>`.
 *
 * Print mode approves its own tool calls and cannot be combined with
 * `--plan`, so the CLI cannot be asked to stay read-only. The sandbox is
 * therefore not optional: the command always runs inside it, with the run
 * export as the only writable project directory, and with an environment
 * reduced to what the CLI needs, so no operator secret is inherited.
 */
final class ProcessKimiCli implements ModelCli
{
    public const NAME = 'kimi-code-cli';

    private const DEFAULT_TIMEOUT_SECONDS = 3600;
    /**
     * Exit code the predecessor `kimi-cli` documents for retryable failures
     * (rate limit, 5xx, timeout). Kimi Code documents no exit codes for `-p`;
     * treating 75 the same way is an assumption until a real run confirms it.
     */
    private const RETRYABLE_EXIT_CODE = 75;
    private const ERROR_TEXT_CHARS = 500;
    private const PASSED_ENVIRONMENT = [
        'PATH', 'HOME', 'USER', 'LOGNAME', 'SHELL', 'LANG', 'LC_ALL', 'LC_CTYPE', 'TERM', 'KIMI_CODE_HOME',
    ];

    /**
     * @param ?int $deadlineSeconds wall-clock budget of one dispatch; null is DEFAULT_TIMEOUT_SECONDS
     * @param callable(): float $clock seconds, monotonic
     */
    public function __construct(
        private readonly ProcessExecutor $executor,
        private readonly KimiStreamParser $parser,
        private readonly SeatbeltSandbox $sandbox,
        private readonly string $kimiBinary,
        private readonly string $cliVersion,
        private readonly ?int $deadlineSeconds,
        private $clock,
    ) {}

    public function dispatch(
        string $prompt,
        string $modelId,
        string $cwd,
        array $allowedTools,
        ?string $effort = null,
    ): ModelResponse {
        // The export is <run>/mock-project inside its own git repository; the agent may write anywhere in <run>.
        $runDirectory = dirname($cwd);
        $env = ['TMPDIR' => $runDirectory . '/.tmp'];
        if (!is_dir($env['TMPDIR'])) {
            mkdir($env['TMPDIR'], 0777, true);
        }
        foreach (self::PASSED_ENVIRONMENT as $name) {
            if (getenv($name) !== false) {
                $env[$name] = (string) getenv($name);
            }
        }

        $startedAt = ($this->clock)();
        $result = $this->executor->execWithTimeout(
            $cwd,
            $this->sandbox->wrap(
                [$this->kimiBinary, '-p', $prompt, '--output-format', 'stream-json', '-m', $modelId],
                $runDirectory,
            ),
            $env,
            $this->deadlineSeconds ?? self::DEFAULT_TIMEOUT_SECONDS,
        );
        $durationMs = (int) round((($this->clock)() - $startedAt) * 1000);

        $summary = $this->parser->parse($result->stdout);
        $isError = !$result->timedOut && ($result->exitCode !== 0 || $summary->assistantMessages === 0);
        $stop = $result->timedOut ? 'deadline' : ($isError ? 'error' : 'end_turn');

        return new ModelResponse(
            isError: $isError,
            resultText: $isError && trim($result->stderr) !== ''
                ? substr(trim($result->stderr), 0, self::ERROR_TEXT_CHARS)
                : $summary->resultText,
            modelIdReported: $summary->model,
            inputTokens: $summary->tokensIn,
            outputTokens: $summary->tokensOut,
            durationMs: $durationMs,
            stopReason: $stop,
            costUsd: 0.0,
            rateLimit: new RateLimitInfo($result->exitCode === self::RETRYABLE_EXIT_CODE ? 'rejected' : 'allowed', null),
            rawStdout: $result->stdout,
            rawStderr: $result->stderr,
            exitCode: $result->exitCode,
            harness: [
                'name' => self::NAME,
                'version' => $this->cliVersion,
                'sandbox' => 'seatbelt',
                'tool_calls' => $summary->toolCalls,
                'unparsed_lines' => $summary->unparsedLines,
                'exit_code' => $result->exitCode,
                'stop' => $stop,
                'deadline_hit' => $result->timedOut,
            ],
        );
    }
}
