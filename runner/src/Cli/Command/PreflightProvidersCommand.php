<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Cli\Command;

use LlmDispatch\Runner\Cli\CommandInterface;
use LlmDispatch\Runner\Config;
use LlmDispatch\Runner\Dispatch\Ollama\OllamaClient;
use LlmDispatch\Runner\State\StateManager;
use RuntimeException;

/**
 * The preflight checks for non-Claude tiers, printed in runner/bin/preflight's
 * line format. Read-only: it lists installed Ollama models and looks for the
 * Kimi binary, and never calls a model.
 */
final class PreflightProvidersCommand implements CommandInterface
{
    private const DIGEST_PREFIX_LENGTH = 12;

    /**
     * @param callable(string): ?string $binaryResolver absolute path of a binary on PATH, or null
     * @param string $kimiFixtureDir where a captured Kimi transcript (captured-*.jsonl) must exist
     */
    public function __construct(
        private readonly Config $config,
        private readonly StateManager $stateManager,
        private readonly OllamaClient $ollama,
        private $binaryResolver,
        private readonly string $kimiFixtureDir,
    ) {}

    public function run(array $args): int
    {
        $pins = $this->stateManager->load()->pinnedModels ?? [];
        $failed = false;

        foreach ($this->config->pinTiers() as $tier) {
            $problem = null;
            $ok = '';
            switch ($this->config->providerFor($tier)) {
                case Config::PROVIDER_OLLAMA:
                    [$problem, $ok] = $this->checkOllama($tier, (string) ($pins[$tier] ?? ''));
                    break;
                case Config::PROVIDER_KIMI:
                    [$problem, $ok] = $this->checkKimi();
                    break;
                default:
                    continue 2;
            }
            $failed = $failed || $problem !== null;
            printf("  %-5s %s: %s\n", $problem === null ? 'OK' : 'FAIL', $tier, $problem ?? $ok);
        }

        return $failed ? 1 : 0;
    }

    /**
     * @return array{0: ?string, 1: string} the problem, or null and the success text
     */
    private function checkOllama(string $tier, string $pin): array
    {
        if (preg_match('/^([^@\s]+)@([0-9a-f]{12,64})$/', $pin, $m) !== 1) {
            return [sprintf('pin as <tag>@<digest>, e.g. --%s=qwen:1b@abc123def456 (`ollama list` shows the id)', $tier), ''];
        }
        [, $tag, $pinnedDigest] = $m;

        try {
            $digest = $this->ollama->modelDigest($tag);
        } catch (RuntimeException $e) {
            return [$e->getMessage(), ''];
        }
        if ($digest === null) {
            return [sprintf('%s is not installed (ollama pull %s)', $tag, $tag), ''];
        }
        if (!str_starts_with($digest, $pinnedDigest)) {
            return [sprintf('%s has digest %s, pinned %s (the tag was re-pulled)', $tag, substr($digest, 0, self::DIGEST_PREFIX_LENGTH), $pinnedDigest), ''];
        }
        return [null, sprintf('%s installed with digest %s', $tag, substr($digest, 0, self::DIGEST_PREFIX_LENGTH))];
    }

    /**
     * @return array{0: ?string, 1: string}
     */
    private function checkKimi(): array
    {
        $binary = ($this->binaryResolver)('kimi');
        if ($binary === null) {
            return ['the `kimi` binary is not on PATH', ''];
        }
        if ((glob($this->kimiFixtureDir . '/captured-*.jsonl') ?: []) === []) {
            return ['no captured stream-json transcript in tests/fixtures/kimi (captured-*.jsonl); the output format is unverified', ''];
        }
        return [null, sprintf('kimi at %s, captured transcript present', $binary)];
    }
}
