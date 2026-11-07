<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Dispatch\Ollama;

use LlmDispatch\Runner\Dispatch\ModelResponse;
use LlmDispatch\Runner\Dispatch\Ollama\OllamaClient;
use LlmDispatch\Runner\Dispatch\Ollama\OllamaTimeoutException;
use LlmDispatch\Runner\Dispatch\Ollama\OllamaToolLoopCli;
use LlmDispatch\Runner\Support\ProcessExecutor;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class OllamaToolLoopCliTest extends TestCase
{
    private const DIGEST = 'abc123def4567890abc123def4567890abc123def4567890abc123def4567890';

    private string $root;
    private float $now = 1000.0;

    protected function setUp(): void
    {
        $this->root = (string) realpath(sys_get_temp_dir()) . '/loop_' . bin2hex(random_bytes(4));
        mkdir($this->root . '/src', 0777, true);
        file_put_contents($this->root . '/src/A.php', "<?php\n// a\n");
        file_put_contents($this->root . '/src/B.php', "<?php\n// b\n");
    }

    protected function tearDown(): void
    {
        (new ProcessExecutor())->exec(sys_get_temp_dir(), ['rm', '-rf', $this->root]);
    }

    /**
     * @param list<array<string, mixed>> $toolCalls each ['name' => ..., 'arguments' => [...]]
     * @return array<string, mixed>
     */
    private function reply(string $content, array $toolCalls = [], int $promptTokens = 10, int $outputTokens = 5): array
    {
        $message = ['role' => 'assistant', 'content' => $content];
        if ($toolCalls !== []) {
            $message['tool_calls'] = array_map(static fn(array $c): array => ['function' => $c], $toolCalls);
        }
        return ['model' => 'qwen:1b', 'message' => $message, 'prompt_eval_count' => $promptTokens, 'eval_count' => $outputTokens, 'done' => true];
    }

    /** @return array<string, mixed> */
    private function writesFindings(): array
    {
        return $this->reply('', [['name' => 'write_file', 'arguments' => ['path' => 'findings.json', 'content' => '{"findings": []}']]]);
    }

    /**
     * @param list<array<string, mixed>|\Throwable> $script one entry per /api/chat call
     */
    private function client(array $script, ?string $digest = self::DIGEST, float $secondsPerCall = 0.0): OllamaClient
    {
        return new class($script, $digest, $secondsPerCall, $this->now) implements OllamaClient {
            /** @var list<array<string, mixed>> */
            public array $payloads = [];
            /** @var list<int> */
            public array $timeouts = [];

            /** @param list<array<string, mixed>|\Throwable> $script */
            public function __construct(
                private array $script,
                private readonly ?string $digest,
                private readonly float $secondsPerCall,
                private float &$now,
            ) {}

            public function chat(array $payload, int $timeoutSeconds): array
            {
                $this->payloads[] = $payload;
                $this->timeouts[] = $timeoutSeconds;
                $this->now += $this->secondsPerCall;
                $next = array_shift($this->script) ?? throw new \LogicException('the loop made more chat calls than scripted');
                if ($next instanceof \Throwable) {
                    throw $next;
                }
                return $next;
            }

            public function modelDigest(string $name): ?string
            {
                return $this->digest;
            }
        };
    }

    private function loop(OllamaClient $client, int $numCtx = 65536, int $maxSteps = 50, ?int $deadlineSeconds = null): OllamaToolLoopCli
    {
        return new OllamaToolLoopCli(
            client: $client,
            executor: new ProcessExecutor(),
            numCtx: $numCtx,
            maxSteps: $maxSteps,
            deadlineSeconds: $deadlineSeconds,
            clock: fn(): float => $this->now,
        );
    }

    private function dispatch(OllamaToolLoopCli $loop, string $modelId = 'qwen:1b'): ModelResponse
    {
        return $loop->dispatch('Review the project.', $modelId, $this->root, []);
    }

    public function testFirstRequestCarriesTheHarnessPreambleAndTheTaskPrompt(): void
    {
        $client = $this->client([$this->writesFindings(), $this->reply('done')]);

        $this->dispatch($this->loop($client));

        $this->assertSame(
            [['system', OllamaToolLoopCli::PREAMBLE], ['user', 'Review the project.']],
            array_map(static fn(array $m): array => [$m['role'], $m['content']], $client->payloads[0]['messages']),
        );
    }

    public function testProjectInstructionFileIsGivenToTheModelAsAnAgentCliWould(): void
    {
        file_put_contents($this->root . '/CLAUDE.md', "# Ticket System\n\nPHP 8.4, Slim 4.\n");
        $client = $this->client([$this->writesFindings(), $this->reply('done')]);

        $response = $this->dispatch($this->loop($client));

        $this->assertSame(
            [
                ['system', OllamaToolLoopCli::PREAMBLE],
                ['system', "Project instructions (CLAUDE.md):\n\n# Ticket System\n\nPHP 8.4, Slim 4.\n"],
                ['user', 'Review the project.'],
                'CLAUDE.md',
            ],
            [
                ...array_map(static fn(array $m): array => [$m['role'], $m['content']], $client->payloads[0]['messages']),
                $response->harness['project_instructions'],
            ],
        );
    }

    public function testRequestNamesTheModelWithoutItsDigestAndPinsTheContextLength(): void
    {
        $client = $this->client([$this->writesFindings(), $this->reply('done')]);

        $this->dispatch($this->loop($client, numCtx: 32000), 'qwen:1b@abc123def456');

        $this->assertSame(
            ['qwen:1b', false, ['num_ctx' => 32000]],
            [$client->payloads[0]['model'], $client->payloads[0]['stream'], $client->payloads[0]['options']],
        );
    }

    public function testRequestOffersTheToolboxTools(): void
    {
        $client = $this->client([$this->writesFindings(), $this->reply('done')]);

        $this->dispatch($this->loop($client));

        $this->assertSame(
            ['list_files', 'read_file', 'search', 'git_diff', 'write_file'],
            array_map(static fn(array $t): string => $t['function']['name'], $client->payloads[0]['tools']),
        );
    }

    public function testToolResultIsFedBackToTheModel(): void
    {
        $client = $this->client([
            $this->reply('', [['name' => 'read_file', 'arguments' => ['path' => 'src/A.php']]]),
            $this->writesFindings(),
            $this->reply('done'),
        ]);

        $this->dispatch($this->loop($client));

        $this->assertSame(
            ['role' => 'tool', 'tool_name' => 'read_file', 'content' => "1\t<?php\n2\t// a\n"],
            $client->payloads[1]['messages'][3],
        );
    }

    public function testToolArgumentsGivenAsAJsonStringAreAccepted(): void
    {
        $client = $this->client([
            $this->reply('', [['name' => 'read_file', 'arguments' => '{"path": "src/B.php"}']]),
            $this->writesFindings(),
            $this->reply('done'),
        ]);

        $this->dispatch($this->loop($client));

        $this->assertSame("1\t<?php\n2\t// b\n", $client->payloads[1]['messages'][3]['content']);
    }

    public function testReplyWithoutAToolCallEndsTheRun(): void
    {
        $response = $this->dispatch($this->loop($this->client([$this->writesFindings(), $this->reply('Two findings written.')])));

        $this->assertSame(
            [false, 'Two findings written.', 'end_turn'],
            [$response->isError, $response->resultText, $response->stopReason],
        );
    }

    public function testModelWritesItsOutputFileThroughTheLoop(): void
    {
        $this->dispatch($this->loop($this->client([$this->writesFindings(), $this->reply('done')])));

        $this->assertSame('{"findings": []}', file_get_contents($this->root . '/findings.json'));
    }

    public function testTokensAreSummedOverEveryModelCall(): void
    {
        $response = $this->dispatch($this->loop($this->client([
            $this->reply('', [['name' => 'write_file', 'arguments' => ['path' => 'findings.json', 'content' => '{}']]], promptTokens: 100, outputTokens: 20),
            $this->reply('done', promptTokens: 150, outputTokens: 7),
        ])));

        $this->assertSame([250, 27], [$response->inputTokens, $response->outputTokens]);
    }

    public function testLocalRunCostsNothing(): void
    {
        $response = $this->dispatch($this->loop($this->client([$this->writesFindings(), $this->reply('done')])));

        $this->assertSame(0.0, $response->costUsd);
    }

    public function testDurationIsMeasuredOnTheRunnersClock(): void
    {
        $client = $this->client([$this->writesFindings(), $this->reply('done')], secondsPerCall: 12.5);

        $this->assertSame(25_000, $this->dispatch($this->loop($client))->durationMs);
    }

    public function testReportsThePinnedTagWithTheInstalledDigest(): void
    {
        $client = $this->client([$this->writesFindings(), $this->reply('done')]);

        $response = $this->dispatch($this->loop($client), 'qwen:1b@abc123def456');

        $this->assertSame('qwen:1b@abc123def456', $response->modelIdReported);
    }

    public function testReportsTheBareTagWhenThePinHasNoDigest(): void
    {
        $response = $this->dispatch($this->loop($this->client([$this->writesFindings(), $this->reply('done')])));

        $this->assertSame('qwen:1b', $response->modelIdReported);
    }

    public function testChangedDigestIsAnErrorThatNamesTheInstalledModelAndCallsNothing(): void
    {
        $client = $this->client([]);

        $response = $this->dispatch($this->loop($client), 'qwen:1b@000000000000');

        $this->assertSame(
            [true, 'qwen:1b@abc123def456', 0],
            [$response->isError, $response->modelIdReported, count($client->payloads)],
        );
    }

    public function testMissingModelIsAnError(): void
    {
        $response = $this->dispatch($this->loop($this->client([], digest: null)));

        $this->assertSame([true, 'Ollama model is not installed: qwen:1b'], [$response->isError, $response->resultText]);
    }

    public function testServerFailureIsAnErrorWithItsMessage(): void
    {
        $response = $this->dispatch($this->loop($this->client([new RuntimeException('HTTP 500 from Ollama')])));

        $this->assertSame([true, 'HTTP 500 from Ollama'], [$response->isError, $response->resultText]);
    }

    public function testStepLimitStopsTheRunWithoutAnError(): void
    {
        $list = $this->reply('', [['name' => 'list_files', 'arguments' => ['path' => '.']]]);

        $response = $this->dispatch($this->loop($this->client([$list, $list, $list]), maxSteps: 3));

        $this->assertSame([false, 'max_steps'], [$response->isError, $response->stopReason]);
    }

    public function testCauseOfAnEarlyStopIsRecordedForTheResultRow(): void
    {
        $list = $this->reply('', [['name' => 'list_files', 'arguments' => ['path' => '.']]]);

        $response = $this->dispatch($this->loop($this->client([$list, $list]), maxSteps: 2));

        $this->assertSame('max_steps', $response->harness['stop']);
    }

    public function testDeadlineStopsTheRunBeforeAnotherModelCall(): void
    {
        $list = $this->reply('', [['name' => 'list_files', 'arguments' => ['path' => '.']]]);
        // 100 s deadline, 30 s kept in reserve: the third call would start at 80 s.
        $client = $this->client([$list, $list, $list], secondsPerCall: 40.0);

        $response = $this->dispatch($this->loop($client, deadlineSeconds: 100));

        $this->assertSame(
            [false, 'deadline', 2, true],
            [$response->isError, $response->stopReason, count($client->payloads), $response->harness['deadline_hit']],
        );
    }

    public function testModelCallIsGivenOnlyTheTimeLeftBeforeTheDeadline(): void
    {
        $client = $this->client([$this->writesFindings(), $this->reply('done')], secondsPerCall: 20.0);

        $this->dispatch($this->loop($client, deadlineSeconds: 100));

        $this->assertSame([70, 50], $client->timeouts);
    }

    public function testModelCallThatTimesOutEndsTheRunAsADeadlineStop(): void
    {
        $client = $this->client([$this->writesFindings(), new OllamaTimeoutException('timed out')]);

        $response = $this->dispatch($this->loop($client, deadlineSeconds: 100));

        $this->assertSame(
            [false, 'deadline', '{"findings": []}'],
            [$response->isError, $response->stopReason, file_get_contents($this->root . '/findings.json')],
        );
    }

    public function testRunThatEndsWithoutAnOutputFileIsRemindedOnce(): void
    {
        $client = $this->client([$this->reply('I found two issues.'), $this->writesFindings(), $this->reply('done')]);

        $response = $this->dispatch($this->loop($client));

        $this->assertSame(
            ['user', OllamaToolLoopCli::REMINDER, 1],
            [$client->payloads[1]['messages'][3]['role'], $client->payloads[1]['messages'][3]['content'], $response->harness['reminders']],
        );
    }

    public function testSecondReplyWithoutAnOutputFileEndsTheRun(): void
    {
        $client = $this->client([$this->reply('I found two issues.'), $this->reply('As I said.')]);

        $response = $this->dispatch($this->loop($client));

        $this->assertSame(['As I said.', false], [$response->resultText, $response->harness['wrote_output']]);
    }

    public function testOldToolResultsAreDroppedWhenTheContextRunsFull(): void
    {
        $read = fn(string $file, int $promptTokens): array => $this->reply(
            '',
            [['name' => 'read_file', 'arguments' => ['path' => $file]]],
            promptTokens: $promptTokens,
        );
        // Context of 1 000 tokens: the second call reports 900 used, above the 80 % mark.
        $client = $this->client([$read('src/A.php', 100), $read('src/B.php', 900), $this->writesFindings(), $this->reply('done')]);

        $response = $this->dispatch($this->loop($client, numCtx: 1000));

        $this->assertSame(
            [OllamaToolLoopCli::DROPPED_RESULT, "1\t<?php\n2\t// b\n", 1],
            [
                $client->payloads[2]['messages'][3]['content'],
                $client->payloads[2]['messages'][5]['content'],
                $response->harness['context_evictions'],
            ],
        );
    }

    public function testOldToolResultsAreDroppedEvenWhenTheServerUnderReportsItsPromptTokens(): void
    {
        // A server that reuses its prompt cache may count only the new tokens of a request,
        // so the loop must not rely on the reported figure alone.
        // Two files of about 2 500 characters each: one fits a 2 000-token context beside the preamble, two do not.
        foreach (['First', 'Second'] as $name) {
            file_put_contents($this->root . "/src/{$name}.php", str_repeat("// 0123456789 0123456789 0123456789 0123456789 0123456789\n", 40));
        }
        $read = fn(string $file): array => $this->reply('', [['name' => 'read_file', 'arguments' => ['path' => $file]]], promptTokens: 10);
        $client = $this->client([$read('src/First.php'), $read('src/Second.php'), $this->writesFindings(), $this->reply('done')]);

        $response = $this->dispatch($this->loop($client, numCtx: 2000));

        $this->assertSame(
            [OllamaToolLoopCli::DROPPED_RESULT, 1],
            [$client->payloads[2]['messages'][3]['content'], $response->harness['context_evictions']],
        );
    }

    public function testRunStopsWhenTheContextIsFullAndNothingCanBeDropped(): void
    {
        $client = $this->client([
            $this->reply('', [['name' => 'read_file', 'arguments' => ['path' => 'src/A.php']]], promptTokens: 1000),
        ]);

        $response = $this->dispatch($this->loop($client, numCtx: 1000));

        $this->assertSame([false, 'context_exhausted'], [$response->isError, $response->stopReason]);
    }

    public function testHarnessDetailsDescribeTheRun(): void
    {
        $client = $this->client([
            $this->reply('', [
                ['name' => 'read_file', 'arguments' => ['path' => 'src/A.php']],
                ['name' => 'read_file', 'arguments' => ['path' => 'src/Missing.php']],
            ], promptTokens: 400),
            $this->writesFindings(),
            $this->reply('done'),
        ]);

        $harness = $this->dispatch($this->loop($client, numCtx: 32000), 'qwen:1b@abc123def456')->harness;

        $this->assertSame(
            [
                'name' => 'runner-tool-loop',
                'version' => 3,
                'steps' => 3,
                'tool_calls' => ['read_file' => 2, 'write_file' => 1],
                'tool_errors' => 1,
                'num_ctx' => 32000,
                'peak_prompt_tokens' => 400,
                'context_evictions' => 0,
                'reminders' => 0,
                'wrote_output' => true,
                'structured_writes' => 0,
                'rejected_writes' => 0,
                'output_valid_json' => true,
                'replies_cut_by_length' => 0,
                'stop' => 'end_turn',
                'deadline_hit' => false,
                'project_instructions' => null,
                'digest' => self::DIGEST,
            ],
            $harness,
        );
    }

    public function testOutputPassedAsAJsonDocumentReachesTheFileAndIsCounted(): void
    {
        $client = $this->client([
            $this->reply('', [['name' => 'write_file', 'arguments' => ['path' => 'findings.json', 'content' => ['findings' => []]]]]),
            $this->reply('done'),
        ]);

        $harness = $this->dispatch($this->loop($client))->harness;

        $this->assertSame(
            [['findings' => []], 1, true],
            [json_decode((string) file_get_contents($this->root . '/findings.json'), true), $harness['structured_writes'], $harness['output_valid_json']],
        );
    }

    public function testOutputValidityIsUnknownWhenNothingWasWritten(): void
    {
        $client = $this->client([$this->reply('I am done.'), $this->reply('As I said.')]);

        $this->assertNull($this->dispatch($this->loop($client))->harness['output_valid_json']);
    }

    /**
     * The server ends a reply with done_reason "length" when it ran out of
     * room for output. An output file that stops mid-document is then the
     * server's cut, not the model's.
     */
    public function testRepliesTheServerCutForLengthAreCounted(): void
    {
        $client = $this->client([
            $this->reply('', [['name' => 'read_file', 'arguments' => ['path' => 'src/A.php']]]) + ['done_reason' => 'stop'],
            $this->writesFindings() + ['done_reason' => 'length'],
            $this->reply('done') + ['done_reason' => 'stop'],
        ]);

        $this->assertSame(1, $this->dispatch($this->loop($client))->harness['replies_cut_by_length']);
    }

    public function testRefusedOutputWriteIsCountedAndTheModelMayWriteAgain(): void
    {
        $client = $this->client([
            $this->reply('', [['name' => 'write_file', 'arguments' => ['path' => 'findings.json', 'content' => '{"findings": [']]]),
            $this->writesFindings(),
            $this->reply('done'),
        ]);

        $harness = $this->dispatch($this->loop($client))->harness;

        $this->assertSame(
            [1, 1, true, true, 'end_turn'],
            [$harness['rejected_writes'], $harness['tool_errors'], $harness['wrote_output'], $harness['output_valid_json'], $harness['stop']],
        );
    }

    public function testRunWhoseOnlyWriteWasRefusedIsRemindedAndLeavesNoFile(): void
    {
        $client = $this->client([
            $this->reply('', [['name' => 'write_file', 'arguments' => ['path' => 'findings.json', 'content' => '{"findings": [']]]),
            $this->reply('I am done.'),
            $this->reply('Still done.'),
        ]);

        $harness = $this->dispatch($this->loop($client))->harness;

        $this->assertSame(
            [1, false, null, 1],
            [$harness['rejected_writes'], $harness['wrote_output'], $harness['output_valid_json'], $harness['reminders']],
        );
    }

    public function testTranscriptRecordsToolCallsForLaterScanning(): void
    {
        $client = $this->client([
            $this->reply('', [['name' => 'read_file', 'arguments' => ['path' => 'src/A.php']]]),
            $this->writesFindings(),
            $this->reply('done'),
        ]);

        $transcript = $this->dispatch($this->loop($client))->rawStdout;

        $this->assertStringContainsString('{"type":"tool_call","name":"read_file","arguments":{"path":"src/A.php"}}', $transcript);
    }
}
