<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests;

use LlmDispatch\Runner\Config;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    public function testLoadsExperimentConfigFromFile(): void
    {
        $config = Config::fromFile($this->writeTempConfig([]));

        $this->assertSame(1, $config->schemaVersion);
        $this->assertSame('t', $config->experimentName);
        $this->assertSame(42, $config->planSeed);
        $this->assertSame(5, $config->nReplicates);
        $this->assertSame(3, $config->maxIterationsPerRun);
        $this->assertSame(1800, $config->maxWallClockSeconds);
    }

    public function testExposesTierList(): void
    {
        $path = $this->writeTempConfig(['tiers' => ['haiku', 'sonnet']]);
        $this->assertSame(['haiku', 'sonnet'], Config::fromFile($path)->tiers);
    }

    public function testExposesTaskIdList(): void
    {
        $path = $this->writeTempConfig(['task_ids' => ['101-a', '108-b']]);
        $this->assertSame(['101-a', '108-b'], Config::fromFile($path)->taskIds);
    }

    public function testThrowsOnMissingFile(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/does not exist/i');

        Config::fromFile('/nonexistent/path/to/config.json');
    }

    public function testThrowsOnInvalidJson(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'cfg');
        file_put_contents($tmp, '{ not valid json');

        try {
            $this->expectException(\JsonException::class);
            Config::fromFile($tmp);
        } finally {
            unlink($tmp);
        }
    }

    public function testReadsJudgeModelWhenPresent(): void
    {
        $path = $this->writeTempConfig(['judge_model' => 'claude-opus-4-8']);
        $this->assertSame('claude-opus-4-8', Config::fromFile($path)->judgeModel);
    }

    public function testJudgeModelDefaultsToNull(): void
    {
        $path = $this->writeTempConfig([]);
        $this->assertNull(Config::fromFile($path)->judgeModel);
    }

    public function testReadsEffortPerTierWhenPresent(): void
    {
        $path = $this->writeTempConfig(['effort' => ['haiku' => 'high']]);
        $this->assertSame(['haiku' => 'high'], Config::fromFile($path)->effort);
    }

    public function testEffortDefaultsToEmpty(): void
    {
        $path = $this->writeTempConfig([]);
        $this->assertSame([], Config::fromFile($path)->effort);
    }

    public function testProviderDefaultsToClaudeForEveryTier(): void
    {
        $this->assertSame('claude', Config::fromFile($this->writeTempConfig([]))->providerFor('haiku'));
    }

    public function testReadsProviderPerTier(): void
    {
        $path = $this->writeTempConfig(['tiers' => ['haiku', 'qwen'], 'providers' => ['qwen' => 'ollama']]);
        $config = Config::fromFile($path);

        $this->assertSame(['claude', 'ollama'], [$config->providerFor('haiku'), $config->providerFor('qwen')]);
    }

    public function testRejectsUnknownProvider(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/unknown provider "openrouter" for tier "haiku"/i');

        Config::fromFile($this->writeTempConfig(['providers' => ['haiku' => 'openrouter']]));
    }

    public function testWallClockCeilingFallsBackToTheTaskValue(): void
    {
        $this->assertSame(1800, Config::fromFile($this->writeTempConfig([]))->wallClockCeilingFor('haiku', 1800));
    }

    public function testWallClockCeilingCanBeRaisedPerTier(): void
    {
        $path = $this->writeTempConfig(['max_wall_clock_seconds_by_tier' => ['haiku' => 3600]]);

        $this->assertSame(3600, Config::fromFile($path)->wallClockCeilingFor('haiku', 1800));
    }

    public function testProviderDeadlineIsTheSmallestCeilingAmongItsTiers(): void
    {
        $path = $this->writeTempConfig([
            'tiers' => ['haiku', 'qwen', 'gemma'],
            'providers' => ['qwen' => 'ollama', 'gemma' => 'ollama'],
            'max_wall_clock_seconds_by_tier' => ['qwen' => 3600, 'gemma' => 2400, 'haiku' => 900],
        ]);

        $this->assertSame(2400, Config::fromFile($path)->providerDeadlineSeconds('ollama'));
    }

    public function testProviderDeadlineIsNullWithoutACeiling(): void
    {
        $path = $this->writeTempConfig(['tiers' => ['qwen'], 'providers' => ['qwen' => 'ollama']]);

        $this->assertNull(Config::fromFile($path)->providerDeadlineSeconds('ollama'));
    }

    public function testReadsProviderSettings(): void
    {
        $path = $this->writeTempConfig(['provider_settings' => ['ollama' => ['num_ctx' => 65536]]]);

        $this->assertSame(['num_ctx' => 65536], Config::fromFile($path)->providerSettings['ollama']);
    }

    /** @param array<string, mixed> $overrides */
    public function testReadsPipelinesAndPinsBothMembersButNotThePipelineTier(): void
    {
        $config = Config::fromFile($this->writeTempConfig([
            'tiers' => ['haiku55', 'plan-fable52'],
            'pipelines' => ['plan-fable52' => ['planner' => 'fable52', 'executor' => 'haiku55']],
        ]));

        $this->assertSame(['planner' => 'fable52', 'executor' => 'haiku55'], $config->pipelines['plan-fable52']);
        $this->assertTrue($config->isPipelineTier('plan-fable52'));
        $this->assertSame(['haiku55', 'fable52'], $config->pinTiers());
    }

    public function testRejectsAPipelineWithoutPlannerOrExecutor(): void
    {
        $path = $this->writeTempConfig(['pipelines' => ['plan-x' => ['planner' => 'fable52']]]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/plan-x/');
        Config::fromFile($path);
    }

    public function testReadsMaxIterationsPerTier(): void
    {
        $config = Config::fromFile($this->writeTempConfig(['max_iterations_by_tier' => ['haiku55' => '1']]));

        $this->assertSame(['haiku55' => 1], $config->maxIterationsByTier);
    }

    private function writeTempConfig(array $overrides): string
    {
        $base = [
            'schema_version' => 1, 'experiment_name' => 't', 'plan_seed' => 42,
            'n_replicates' => 5, 'max_iterations_per_run' => 3,
            'max_wall_clock_seconds' => 1800, 'tiers' => ['haiku'],
            'task_ids' => ['001-x'],
            'pinned_models' => ['haiku' => null],
            'policy' => 'retry-only',
            'db' => ['host' => 'h', 'port' => 1, 'database' => 'd', 'user' => 'u', 'password' => 'p'],
        ];
        $path = sys_get_temp_dir() . '/cfg-' . bin2hex(random_bytes(4)) . '.json';
        file_put_contents($path, json_encode(array_merge($base, $overrides), JSON_THROW_ON_ERROR));
        return $path;
    }
}
