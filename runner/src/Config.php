<?php

declare(strict_types=1);

namespace LlmDispatch\Runner;

final class Config
{
    public const PROVIDER_CLAUDE = 'claude';
    public const PROVIDER_OLLAMA = 'ollama';
    public const PROVIDER_KIMI = 'kimi';
    private const PROVIDERS = [self::PROVIDER_CLAUDE, self::PROVIDER_OLLAMA, self::PROVIDER_KIMI];

    /**
     * @param list<string> $tiers
     * @param list<string> $taskIds
     * @param array<string, string|null> $pinnedModels
     * @param array<string, mixed> $db
     * @param array<string, string> $effort tier => --effort level; tiers left out run at the CLI default
     * @param array<string, list<string>> $escalationChains chain tier => member tiers, cheapest first; a run
     *        on a chain tier dispatches iteration i to member i and stops at the first pass (v5 P6)
     * @param array<string, string> $providers tier => dispatch adapter (see PROVIDERS); tiers left out are Claude
     * @param array<string, int> $maxWallClockByTier tier => wall-clock ceiling in seconds, replacing the task's
     * @param array<string, array<string, mixed>> $providerSettings provider => adapter settings
     * @param array<string, array{planner: string, executor: string}> $pipelines pipeline tier => member tiers; a run
     *        on a pipeline tier has the planner write a plan, then the executor implement it (v8)
     * @param array<string, int> $maxIterationsByTier tier => iteration budget, replacing the task's
     */
    public function __construct(
        public readonly int $schemaVersion,
        public readonly string $experimentName,
        public readonly int $planSeed,
        public readonly int $nReplicates,
        public readonly int $maxIterationsPerRun,
        public readonly int $maxWallClockSeconds,
        public readonly array $tiers,
        public readonly array $taskIds,
        public readonly array $pinnedModels,
        public readonly string $policy,
        public readonly array $db,
        public readonly ?string $judgeModel = null,
        public readonly array $effort = [],
        public readonly array $escalationChains = [],
        public readonly array $providers = [],
        public readonly array $maxWallClockByTier = [],
        public readonly array $providerSettings = [],
        public readonly array $pipelines = [],
        public readonly array $maxIterationsByTier = [],
    ) {}

    public function isPipelineTier(string $tier): bool
    {
        return isset($this->pipelines[$tier]);
    }

    public function providerFor(string $tier): string
    {
        return $this->providers[$tier] ?? self::PROVIDER_CLAUDE;
    }

    public function wallClockCeilingFor(string $tier, int $taskCeilingSeconds): int
    {
        return $this->maxWallClockByTier[$tier] ?? $taskCeilingSeconds;
    }

    /**
     * The deadline an adapter that stops itself must respect: the smallest
     * per-tier ceiling among the provider's tiers, so no run of it can be
     * cut off by the coordinator instead. Null when none of them has one.
     */
    public function providerDeadlineSeconds(string $provider): ?int
    {
        $ceilings = [];
        foreach ($this->tiers as $tier) {
            if ($this->providerFor($tier) === $provider && isset($this->maxWallClockByTier[$tier])) {
                $ceilings[] = $this->maxWallClockByTier[$tier];
            }
        }
        return $ceilings === [] ? null : min($ceilings);
    }

    public function isChainTier(string $tier): bool
    {
        return isset($this->escalationChains[$tier]);
    }

    /**
     * Tiers that need a pinned model id: every plain tier plus every chain and
     * pipeline member; the chain and pipeline tiers themselves are never pinned.
     *
     * @return list<string>
     */
    public function pinTiers(): array
    {
        $tiers = [];
        foreach ($this->tiers as $tier) {
            $members = match (true) {
                $this->isChainTier($tier) => $this->escalationChains[$tier],
                $this->isPipelineTier($tier) => [$this->pipelines[$tier]['planner'], $this->pipelines[$tier]['executor']],
                default => [$tier],
            };
            foreach ($members as $t) {
                $tiers[$t] = true;
            }
        }
        return array_keys($tiers);
    }

    public static function fromFile(string $path): self
    {
        if (!is_file($path)) {
            throw new \RuntimeException("Config file does not exist: {$path}");
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException("Cannot read config file: {$path}");
        }

        /** @var array<string, mixed> $data */
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        foreach ((array) ($data['providers'] ?? []) as $tier => $provider) {
            if (!in_array($provider, self::PROVIDERS, true)) {
                throw new \RuntimeException(sprintf('Unknown provider "%s" for tier "%s" in %s', $provider, $tier, $path));
            }
        }

        $pipelines = [];
        foreach ((array) ($data['pipelines'] ?? []) as $tier => $members) {
            $members = (array) $members;
            if (!isset($members['planner'], $members['executor'])) {
                throw new \RuntimeException(sprintf('Pipeline "%s" needs a planner and an executor in %s', $tier, $path));
            }
            $pipelines[(string) $tier] = ['planner' => (string) $members['planner'], 'executor' => (string) $members['executor']];
        }

        return new self(
            schemaVersion: (int) $data['schema_version'],
            experimentName: (string) $data['experiment_name'],
            planSeed: (int) $data['plan_seed'],
            nReplicates: (int) $data['n_replicates'],
            maxIterationsPerRun: (int) $data['max_iterations_per_run'],
            maxWallClockSeconds: (int) $data['max_wall_clock_seconds'],
            tiers: array_values((array) $data['tiers']),
            taskIds: array_values((array) $data['task_ids']),
            pinnedModels: (array) $data['pinned_models'],
            policy: (string) $data['policy'],
            db: (array) $data['db'],
            judgeModel: isset($data['judge_model']) ? (string) $data['judge_model'] : null,
            effort: (array) ($data['effort'] ?? []),
            escalationChains: array_map(
                static fn(array $members): array => array_values(array_map('strval', $members)),
                (array) ($data['escalation_chains'] ?? []),
            ),
            providers: (array) ($data['providers'] ?? []),
            maxWallClockByTier: array_map('intval', (array) ($data['max_wall_clock_seconds_by_tier'] ?? [])),
            providerSettings: (array) ($data['provider_settings'] ?? []),
            pipelines: $pipelines,
            maxIterationsByTier: array_map('intval', (array) ($data['max_iterations_by_tier'] ?? [])),
        );
    }
}
