<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Dispatch;

use LlmDispatch\Runner\Config;
use LlmDispatch\Runner\Dispatch\AdapterFactory;
use LlmDispatch\Runner\Dispatch\Kimi\ProcessKimiCli;
use LlmDispatch\Runner\Dispatch\Ollama\OllamaToolLoopCli;
use LlmDispatch\Runner\Support\ProcessExecutor;
use LlmDispatch\Runner\Support\ProcessResult;
use PHPUnit\Framework\TestCase;

final class AdapterFactoryTest extends TestCase
{
    /**
     * @param list<string> $tiers
     * @param array<string, string> $providers
     */
    private function config(array $tiers, array $providers): Config
    {
        return new Config(
            schemaVersion: 1,
            experimentName: 't',
            planSeed: 1,
            nReplicates: 1,
            maxIterationsPerRun: 1,
            maxWallClockSeconds: 1800,
            tiers: $tiers,
            taskIds: ['103-code-review'],
            pinnedModels: [],
            policy: 'retry-only',
            db: [],
            providers: $providers,
        );
    }

    private function factory(?string $kimiBinary): AdapterFactory
    {
        $executor = new class extends ProcessExecutor {
            public function exec(string $cwd, array $command, ?array $env = null): ProcessResult
            {
                return new ProcessResult(0, "kimi 1.2.3\n", '');
            }
        };

        return new AdapterFactory(
            executor: $executor,
            repoRoot: '/srv/projects/experiment',
            clock: static fn(): float => 0.0,
            binaryResolver: static fn(string $name): ?string => $kimiBinary,
        );
    }

    public function testClaudeOnlyCampaignNeedsNoAdapter(): void
    {
        $this->assertSame([], $this->factory(null)->forConfig($this->config(['haiku55', 'opus55'], [])));
    }

    public function testOllamaTierGetsTheToolLoop(): void
    {
        $adapters = $this->factory(null)->forConfig($this->config(['qwen'], ['qwen' => 'ollama']));

        $this->assertInstanceOf(OllamaToolLoopCli::class, $adapters['ollama']);
    }

    public function testOnlyTheProvidersTheCampaignUsesAreBuilt(): void
    {
        $adapters = $this->factory(null)->forConfig($this->config(['haiku55', 'qwen'], ['qwen' => 'ollama']));

        $this->assertSame(['ollama'], array_keys($adapters));
    }

    public function testKimiTierGetsTheKimiCli(): void
    {
        $adapters = $this->factory('/opt/kimi/bin/kimi')->forConfig($this->config(['k3'], ['k3' => 'kimi']));

        $this->assertInstanceOf(ProcessKimiCli::class, $adapters['kimi']);
    }

    public function testKimiTierWithoutTheBinaryIsRefusedWithAnExplanation(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('A tier uses the kimi provider but the `kimi` binary is not on PATH');

        $this->factory(null)->forConfig($this->config(['k3'], ['k3' => 'kimi']));
    }
}
