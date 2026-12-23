<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Cli\Command;

use LlmDispatch\Runner\Cli\Command\ValidateTasksCommand;
use PHPUnit\Framework\TestCase;

final class ValidateTasksCommandTest extends TestCase
{
    public function testPassesWithValidFindingsTask(): void
    {
        $tasksDir = $this->tempDir();
        $repoRoot = $this->tempDir();

        file_put_contents($tasksDir . '/900-valid-findings.prompt.md', "Do the thing.\n");
        mkdir($repoRoot . '/tasks/ground-truth', 0o777, true);
        file_put_contents(
            $repoRoot . '/tasks/ground-truth/900.json',
            (string) json_encode(['defects' => [
                [
                    'id' => 'd1',
                    'file' => 'src/A.php',
                    'defect_class' => 'sqli',
                    'line' => 10,
                    'span_start' => null,
                    'span_end' => null,
                    'detectability_proof' => 'p',
                ],
            ]]),
        );
        file_put_contents($tasksDir . '/900-valid-findings.json', (string) json_encode([
            'id' => '900-valid-findings',
            'prompt_file' => '900-valid-findings.prompt.md',
            'success_criteria' => [
                ['type' => 'findings_score', 'ground_truth' => '900.json', 'recall_min' => 0.8, 'precision_min' => 0.8],
            ],
        ]));

        $cmd = new ValidateTasksCommand($tasksDir, $repoRoot);
        $this->expectOutputRegex('/OK/');
        $exit = $cmd->run([]);

        self::assertSame(0, $exit);
    }

    public function testFailsOnMalformedGroundTruth(): void
    {
        $tasksDir = $this->tempDir();
        $repoRoot = $this->tempDir();

        file_put_contents($tasksDir . '/901-bad-gt.prompt.md', "Do the thing.\n");
        mkdir($repoRoot . '/tasks/ground-truth', 0o777, true);
        file_put_contents($repoRoot . '/tasks/ground-truth/901.json', '{not valid json');
        file_put_contents($tasksDir . '/901-bad-gt.json', (string) json_encode([
            'id' => '901-bad-gt',
            'prompt_file' => '901-bad-gt.prompt.md',
            'success_criteria' => [
                ['type' => 'findings_score', 'ground_truth' => '901.json', 'recall_min' => 0.8, 'precision_min' => 0.8],
            ],
        ]));

        $cmd = new ValidateTasksCommand($tasksDir, $repoRoot);
        $this->expectOutputRegex('/FAIL/');
        $exit = $cmd->run([]);

        self::assertSame(2, $exit);
    }

    public function testFailsOnMissingRubric(): void
    {
        $tasksDir = $this->tempDir();
        $repoRoot = $this->tempDir();

        file_put_contents($tasksDir . '/902-bad-rubric.prompt.md', "Do the thing.\n");
        file_put_contents($tasksDir . '/902-bad-rubric.json', (string) json_encode([
            'id' => '902-bad-rubric',
            'prompt_file' => '902-bad-rubric.prompt.md',
            'success_criteria' => [
                ['type' => 'rubric_score', 'rubric' => 'nonexistent.json', 'threshold' => 4],
            ],
        ]));

        $cmd = new ValidateTasksCommand($tasksDir, $repoRoot);
        $this->expectOutputRegex('/FAIL/');
        $exit = $cmd->run([]);

        self::assertSame(2, $exit);
    }

    public function testFailsOnMissingPromptFile(): void
    {
        $tasksDir = $this->tempDir();
        $repoRoot = $this->tempDir();

        file_put_contents($tasksDir . '/903-missing-prompt.json', (string) json_encode([
            'id' => '903-missing-prompt',
            'prompt_file' => '903-missing-prompt.prompt.md',
            'success_criteria' => [],
        ]));

        $cmd = new ValidateTasksCommand($tasksDir, $repoRoot);
        $this->expectOutputRegex('/FAIL/');
        $exit = $cmd->run([]);

        self::assertSame(2, $exit);
    }

    public function testFailsOnMissingPromptAppendFile(): void
    {
        $tasksDir = $this->tempDir();
        $repoRoot = $this->tempDir();

        file_put_contents($tasksDir . '/904-variant.prompt.md', "Do the thing.\n");
        file_put_contents($tasksDir . '/904-variant.json', (string) json_encode([
            'id' => '904-variant',
            'prompt_file' => '904-variant.prompt.md',
            'prompt_append_file' => '904-missing-append.md',
            'success_criteria' => [],
        ]));

        $cmd = new ValidateTasksCommand($tasksDir, $repoRoot);
        $this->expectOutputRegex('/prompt_append_file missing/');
        $exit = $cmd->run([]);

        self::assertSame(2, $exit);
    }

    /**
     * v5-notax regression (2026-10-29): a task variant that declares shared
     * fixtures must fail validation when that directory does not exist, so a
     * campaign cannot start with PLAN.md / the PR patch silently missing.
     */
    public function testFailsWhenDeclaredFixturesDirIsMissing(): void
    {
        $tasksDir = $this->tempDir();
        $repoRoot = $this->tempDir();
        $this->writeExportTask($tasksDir, '903-variant', ['fixtures' => '903-original']);

        $cmd = new ValidateTasksCommand($tasksDir, $repoRoot);
        $this->expectOutputRegex('/FAIL.*fixtures dir missing/s');
        $exit = $cmd->run([]);

        self::assertSame(2, $exit);
    }

    public function testPassesWhenDeclaredFixturesDirExists(): void
    {
        $tasksDir = $this->tempDir();
        $repoRoot = $this->tempDir();
        mkdir($repoRoot . '/tasks/fixtures/903-original', 0o777, true);
        $this->writeExportTask($tasksDir, '903-variant', ['fixtures' => '903-original']);

        $cmd = new ValidateTasksCommand($tasksDir, $repoRoot);
        $this->expectOutputRegex('/OK 903-variant: fixtures dir readable \(903-original\)/');
        $exit = $cmd->run([]);

        self::assertSame(0, $exit);
    }

    /** @param array<string, mixed> $extra */
    private function writeExportTask(string $tasksDir, string $id, array $extra): void
    {
        file_put_contents($tasksDir . '/' . $id . '.prompt.md', "Do the thing.\n");
        file_put_contents($tasksDir . '/' . $id . '.json', (string) json_encode([
            'id' => $id,
            'prompt_file' => $id . '.prompt.md',
            'export_ref' => 'scaffold_complete',
            'success_criteria' => [['type' => 'phpunit']],
        ] + $extra));
    }

    public function testVacuousPassOnEmptyTasksDir(): void
    {
        $tasksDir = $this->tempDir();
        $repoRoot = $this->tempDir();

        $cmd = new ValidateTasksCommand($tasksDir, $repoRoot);
        $this->expectOutputRegex('/WARN/');
        $exit = $cmd->run([]);

        self::assertSame(0, $exit);
    }

    private function tempDir(): string
    {
        $dir = sys_get_temp_dir() . '/validate-tasks-test-' . bin2hex(random_bytes(6));
        mkdir($dir, 0o777, true);
        return $dir;
    }
}
