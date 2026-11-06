<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Dispatch;

use LlmDispatch\Runner\Config;
use LlmDispatch\Runner\Dispatch\Kimi\KimiStreamParser;
use LlmDispatch\Runner\Dispatch\Kimi\ProcessKimiCli;
use LlmDispatch\Runner\Dispatch\Ollama\HttpOllamaClient;
use LlmDispatch\Runner\Dispatch\Ollama\OllamaToolLoopCli;
use LlmDispatch\Runner\Dispatch\Sandbox\SeatbeltSandbox;
use LlmDispatch\Runner\Support\ProcessExecutor;
use RuntimeException;

/**
 * Builds the non-Claude adapters a campaign's tiers name, from the
 * `providers` and `provider_settings` keys of its config.
 */
final class AdapterFactory
{
    public const DEFAULT_OLLAMA_URL = 'http://127.0.0.1:11434';
    private const DEFAULT_NUM_CTX = 65536;
    private const DEFAULT_MAX_STEPS = 200;

    /**
     * @param callable(): float $clock seconds, monotonic
     * @param callable(string): ?string $binaryResolver absolute path of a binary on PATH, or null
     */
    public function __construct(
        private readonly ProcessExecutor $executor,
        private readonly string $repoRoot,
        private $clock,
        private $binaryResolver,
    ) {}

    /**
     * @return array<string, ModelCli> keyed by provider, for RunCoordinator
     */
    public function forConfig(Config $config): array
    {
        $adapters = [];
        foreach ($config->pinTiers() as $tier) {
            $provider = $config->providerFor($tier);
            if ($provider === Config::PROVIDER_CLAUDE || isset($adapters[$provider])) {
                continue;
            }
            $settings = $config->providerSettings[$provider] ?? [];
            $deadline = $config->providerDeadlineSeconds($provider);
            $adapters[$provider] = $provider === Config::PROVIDER_OLLAMA
                ? $this->ollama($settings, $deadline)
                : $this->kimi($settings, $deadline);
        }
        return $adapters;
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function ollama(array $settings, ?int $deadlineSeconds): OllamaToolLoopCli
    {
        return new OllamaToolLoopCli(
            client: new HttpOllamaClient((string) ($settings['base_url'] ?? self::DEFAULT_OLLAMA_URL)),
            executor: $this->executor,
            numCtx: (int) ($settings['num_ctx'] ?? self::DEFAULT_NUM_CTX),
            maxSteps: (int) ($settings['max_steps'] ?? self::DEFAULT_MAX_STEPS),
            deadlineSeconds: $deadlineSeconds,
            clock: $this->clock,
        );
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function kimi(array $settings, ?int $deadlineSeconds): ProcessKimiCli
    {
        $binary = ($this->binaryResolver)('kimi')
            ?? throw new RuntimeException('A tier uses the kimi provider but the `kimi` binary is not on PATH');
        $home = (string) getenv('HOME');
        $kimiHome = (string) (getenv('KIMI_CODE_HOME') ?: $home . '/.kimi-code');

        return new ProcessKimiCli(
            executor: $this->executor,
            parser: new KimiStreamParser(),
            sandbox: new SeatbeltSandbox(
                // The operator's home, and the directory the experiment repo sits in: answer keys and sibling projects.
                deniedReadPaths: [$home, dirname($this->repoRoot), ...(array) ($settings['denied_read_paths'] ?? [])],
                allowedReadPaths: [$kimiHome, dirname(realpath($binary) ?: $binary), ...(array) ($settings['readable_paths'] ?? [])],
                writablePaths: [$kimiHome],
            ),
            kimiBinary: $binary,
            cliVersion: trim($this->executor->exec($this->repoRoot, [$binary, '--version'])->stdout),
            deadlineSeconds: $deadlineSeconds,
            clock: $this->clock,
        );
    }
}
