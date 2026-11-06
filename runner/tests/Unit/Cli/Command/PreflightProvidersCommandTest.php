<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Cli\Command;

use LlmDispatch\Runner\Cli\Command\PreflightProvidersCommand;
use LlmDispatch\Runner\Config;
use LlmDispatch\Runner\Dispatch\Ollama\OllamaClient;
use LlmDispatch\Runner\State\State;
use LlmDispatch\Runner\State\StateManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PreflightProvidersCommandTest extends TestCase
{
    private const DIGEST = 'abc123def4567890abc123def4567890abc123def4567890abc123def4567890';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/preflight_' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/kimi-fixtures', 0777, true);
    }

    /**
     * @param array<string, string> $providers tier => provider
     * @param array<string, string> $pins tier => pinned model id
     * @return array{0: int, 1: string} exit code and printed lines
     */
    private function preflight(array $providers, array $pins, ?string $installedDigest = self::DIGEST, bool $serverUp = true, ?string $kimiBinary = null): array
    {
        $state = new StateManager($this->dir . '/state.json');
        $state->save(State::empty()->withPinnedModels($pins));

        $ollama = new class($installedDigest, $serverUp) implements OllamaClient {
            public function __construct(private readonly ?string $digest, private readonly bool $serverUp) {}

            public function chat(array $payload, int $timeoutSeconds): array
            {
                throw new \LogicException('preflight must not call a model');
            }

            public function modelDigest(string $name): ?string
            {
                return $this->serverUp ? $this->digest : throw new RuntimeException('Ollama is not reachable at http://127.0.0.1:11434: refused');
            }
        };

        $command = new PreflightProvidersCommand(
            config: new Config(
                schemaVersion: 1,
                experimentName: 't',
                planSeed: 1,
                nReplicates: 1,
                maxIterationsPerRun: 1,
                maxWallClockSeconds: 1800,
                tiers: array_keys($pins),
                taskIds: ['103-code-review'],
                pinnedModels: [],
                policy: 'retry-only',
                db: [],
                providers: $providers,
            ),
            stateManager: $state,
            ollama: $ollama,
            binaryResolver: static fn(string $name): ?string => $kimiBinary,
            kimiFixtureDir: $this->dir . '/kimi-fixtures',
        );

        ob_start();
        $exit = $command->run([]);

        return [$exit, (string) ob_get_clean()];
    }

    public function testClaudeOnlyCampaignPrintsNothingAndPasses(): void
    {
        $this->assertSame([0, ''], $this->preflight([], ['haiku55' => 'claude-haiku-5-5']));
    }

    public function testOllamaTierWithTheInstalledDigestPasses(): void
    {
        $this->assertSame(
            [0, "  OK    qwen: qwen:1b installed with digest abc123def456\n"],
            $this->preflight(['qwen' => 'ollama'], ['qwen' => 'qwen:1b@abc123def456']),
        );
    }

    public function testOllamaPinWithoutADigestFails(): void
    {
        $this->assertSame(
            [1, "  FAIL  qwen: pin as <tag>@<digest>, e.g. --qwen=qwen:1b@abc123def456 (`ollama list` shows the id)\n"],
            $this->preflight(['qwen' => 'ollama'], ['qwen' => 'qwen:1b']),
        );
    }

    public function testOllamaModelThatIsNotInstalledFails(): void
    {
        $this->assertSame(
            [1, "  FAIL  qwen: qwen:1b is not installed (ollama pull qwen:1b)\n"],
            $this->preflight(['qwen' => 'ollama'], ['qwen' => 'qwen:1b@abc123def456'], installedDigest: null),
        );
    }

    public function testOllamaModelWithAnotherDigestFails(): void
    {
        $this->assertSame(
            [1, "  FAIL  qwen: qwen:1b has digest abc123def456, pinned 000000000000 (the tag was re-pulled)\n"],
            $this->preflight(['qwen' => 'ollama'], ['qwen' => 'qwen:1b@000000000000']),
        );
    }

    public function testUnreachableOllamaServerFails(): void
    {
        $this->assertSame(
            [1, "  FAIL  qwen: Ollama is not reachable at http://127.0.0.1:11434: refused\n"],
            $this->preflight(['qwen' => 'ollama'], ['qwen' => 'qwen:1b@abc123def456'], serverUp: false),
        );
    }

    public function testKimiTierWithoutTheBinaryFails(): void
    {
        [$exit, $out] = $this->preflight(['k3' => 'kimi'], ['k3' => 'k3']);

        $this->assertSame([1, true], [$exit, str_contains($out, "  FAIL  k3: the `kimi` binary is not on PATH\n")]);
    }

    public function testKimiTierWithoutACapturedTranscriptFails(): void
    {
        [$exit, $out] = $this->preflight(['k3' => 'kimi'], ['k3' => 'k3'], kimiBinary: '/opt/kimi/bin/kimi');

        $this->assertSame(
            [1, "  FAIL  k3: no captured stream-json transcript in tests/fixtures/kimi (captured-*.jsonl); the output format is unverified\n"],
            [$exit, $out],
        );
    }

    public function testKimiTierWithBinaryAndCapturedTranscriptPasses(): void
    {
        file_put_contents($this->dir . '/kimi-fixtures/captured-1.2.3.jsonl', '{}');

        $this->assertSame(
            [0, "  OK    k3: kimi at /opt/kimi/bin/kimi, captured transcript present\n"],
            $this->preflight(['k3' => 'kimi'], ['k3' => 'k3'], kimiBinary: '/opt/kimi/bin/kimi'),
        );
    }
}
