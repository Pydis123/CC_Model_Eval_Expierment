<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Evaluator\Check;

use LlmDispatch\Runner\Dispatch\ClaudeCli;
use LlmDispatch\Runner\Dispatch\ClaudeCliResponse;
use LlmDispatch\Runner\Dispatch\RateLimitInfo;
use LlmDispatch\Runner\Evaluator\Check\FindingsScoreCheck;
use LlmDispatch\Runner\Judge\JudgeClient;
use PHPUnit\Framework\TestCase;

final class FindingsScoreCheckTest extends TestCase
{
    public function testAllMatchedNeedsNoJudgeAndPasses(): void
    {
        $wt = $this->worktreeWithArtifact((string) json_encode(['findings' => [
            ['file' => 'src/A.php', 'line' => 100, 'defect_class' => 'sqli', 'explanation' => 'x'],
        ]]));
        $gtPath = $this->groundTruthFile([['id' => 'd1', 'file' => 'src/A.php',
            'defect_class' => 'sqli', 'line' => 100, 'span_start' => null, 'span_end' => null,
            'detectability_proof' => 'p']]);
        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.5, 0.6, 25, null);
        $result = $check->run($wt);
        $this->assertTrue($result->passed);
        $this->assertEqualsWithDelta(1.0, $result->details['metrics']['recall'], 0.001);
    }

    public function testMissingArtifactFailsWithFlag(): void
    {
        $wt = $this->emptyWorktree();
        $check = new FindingsScoreCheck($this->groundTruthFile([]), 'findings.json', 0.5, 0.6, 25, null);
        $result = $check->run($wt);
        $this->assertFalse($result->passed);
        $this->assertTrue($result->details['artifact_missing']);
    }

    public function testHallucinationVerdictLowersAdjustedPrecision(): void
    {
        $wt = $this->worktreeWithArtifact((string) json_encode(['findings' => [
            ['file' => 'src/A.php', 'line' => 100, 'defect_class' => 'sqli', 'explanation' => 'x'],
            ['file' => 'src/B.php', 'line' => 5, 'defect_class' => 'xss', 'explanation' => 'y'],
        ]]));
        $gtPath = $this->groundTruthFile([['id' => 'd1', 'file' => 'src/A.php',
            'defect_class' => 'sqli', 'line' => 100, 'span_start' => null, 'span_end' => null,
            'detectability_proof' => 'p']]);
        $judge = new JudgeClient($this->fakeCli(['{"verdict": "hallucination"}']), 'claude-opus-4-8', '/tmp');
        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.5, 0.6, 25, $judge);
        $result = $check->run($wt);
        $this->assertFalse($result->passed);
        $this->assertEqualsWithDelta(0.5, $result->details['metrics']['precision_adjusted'], 0.001);
        $this->assertSame(1, $result->details['metrics']['hallucinations']);
    }

    public function testRecallBelowThresholdFails(): void
    {
        $wt = $this->worktreeWithArtifact((string) json_encode(['findings' => [
            ['file' => 'src/A.php', 'line' => 100, 'defect_class' => 'sqli', 'explanation' => 'x'],
        ]]));
        $gtPath = $this->groundTruthFile([
            ['id' => 'd1', 'file' => 'src/A.php', 'defect_class' => 'sqli', 'line' => 100,
                'span_start' => null, 'span_end' => null, 'detectability_proof' => 'p'],
            ['id' => 'd2', 'file' => 'src/B.php', 'defect_class' => 'xss', 'line' => 10,
                'span_start' => null, 'span_end' => null, 'detectability_proof' => 'p'],
        ]);
        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.6, 0.6, 25, null);
        $result = $check->run($wt);
        $this->assertFalse($result->passed);
        $this->assertEqualsWithDelta(0.5, $result->details['metrics']['recall'], 0.001);
    }

    private function worktreeWithArtifact(string $json): string
    {
        $dir = $this->emptyWorktree();
        mkdir($dir . '/mock-project');
        file_put_contents($dir . '/mock-project/findings.json', $json);
        return $dir;
    }

    private function emptyWorktree(): string
    {
        $dir = sys_get_temp_dir() . '/fsc_' . bin2hex(random_bytes(6));
        mkdir($dir, 0o777, true);
        return $dir;
    }

    /**
     * @param list<array<string, mixed>> $defects
     */
    private function groundTruthFile(array $defects): string
    {
        $path = sys_get_temp_dir() . '/gt_' . bin2hex(random_bytes(6)) . '.json';
        file_put_contents($path, (string) json_encode(['defects' => $defects]));
        return $path;
    }

    /** @param list<string> $texts */
    public function testTriagePromptCarriesExcerptFromWorktreeFile(): void
    {
        // Build worktree with real source file containing 100 numbered lines
        $wt = $this->emptyWorktree();
        mkdir($wt . '/mock-project/src', 0o777, true);
        $lines = [];
        for ($i = 1; $i <= 100; $i++) {
            if ($i === 10) {
                $lines[] = '// M010.';
            } elseif ($i === 20) {
                $lines[] = '// M020.';
            } elseif ($i === 60) {
                $lines[] = '// M060.';
            } elseif ($i === 100) {
                $lines[] = '// M100.';
            } else {
                $lines[] = '// line ' . $i;
            }
        }
        file_put_contents($wt . '/mock-project/src/A.php', implode("\n", $lines));

        // Create findings.json with one finding at line 60 (not in ground truth)
        file_put_contents($wt . '/mock-project/findings.json', (string) json_encode(['findings' => [
            ['file' => 'mock-project/src/A.php', 'line' => 60, 'defect_class' => 'unknown_class', 'explanation' => 'test'],
        ]]));

        // Ground truth has a defect in a different file so it is non-empty
        $gtPath = $this->groundTruthFile([['id' => 'd1', 'file' => 'src/B.php',
            'defect_class' => 'sqli', 'line' => 50, 'span_start' => null, 'span_end' => null,
            'detectability_proof' => 'p']]);

        // Create fake CLI that captures prompts
        $fakeCli = $this->fakeCli(['{"verdict": "hallucination"}']);
        $judge = new JudgeClient($fakeCli, 'claude-opus-4-8', '/tmp');
        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.5, 0.6, 25, $judge);
        $result = $check->run($wt);

        // Should have triggered judge and recorded a hallucination
        $this->assertFalse($result->passed);
        $this->assertSame(1, $result->details['metrics']['hallucinations']);

        // Verify the prompt was captured and contains expected content
        $this->assertCount(1, $fakeCli->prompts);
        $prompt = $fakeCli->prompts[0];

        // A 100-line file is sent whole: every marker is present, including line 10
        $this->assertStringContainsString('// M060.', $prompt, 'Prompt should contain the target line marker');
        $this->assertStringContainsString('// M020.', $prompt);
        $this->assertStringContainsString('// M100.', $prompt);
        $this->assertStringContainsString('// M010.', $prompt, 'Short files go to the judge whole');
        $this->assertStringContainsString('lines 1-100 of 100', $prompt);

        // Assert no fallback message
        $this->assertStringNotContainsString('(file not present)', $prompt, 'Prompt should contain actual file content');

        // Verdict definitions and template line are present
        $this->assertStringContainsString('matches_seeded:<id>', $prompt);
        $this->assertStringContainsString('Reply ONLY with JSON', $prompt, 'Prompt should contain template instruction');
    }

    public function testTriagePromptUsesWindowForLongFiles(): void
    {
        $wt = $this->emptyWorktree();
        mkdir($wt . '/mock-project/src', 0o777, true);
        $lines = [];
        for ($i = 1; $i <= 400; $i++) {
            $lines[] = sprintf('// L%03d', $i);
        }
        file_put_contents($wt . '/mock-project/src/A.php', implode("\n", $lines));
        file_put_contents($wt . '/mock-project/findings.json', (string) json_encode(['findings' => [
            ['file' => 'src/A.php', 'line' => 200, 'defect_class' => 'x', 'explanation' => 'test'],
        ]]));
        $gtPath = $this->groundTruthFile([['id' => 'd1', 'file' => 'src/B.php',
            'defect_class' => 'sqli', 'line' => 50, 'span_start' => null, 'span_end' => null,
            'detectability_proof' => 'p']]);

        $fakeCli = $this->fakeCli(['{"verdict": "hallucination"}']);
        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.5, 0.6, 25, new JudgeClient($fakeCli, 'j', '/tmp'));
        $check->run($wt);

        $prompt = $fakeCli->prompts[0];
        $this->assertStringContainsString('lines 140-260 of 400', $prompt);
        $this->assertStringContainsString('// L140', $prompt);
        $this->assertStringContainsString('// L260', $prompt);
        $this->assertStringNotContainsString('// L139', $prompt);
        $this->assertStringNotContainsString('// L261', $prompt);
    }

    /**
     * Judge prompt v2 (2026-10-30 calibration): the judge sees every seeded
     * defect of the task, with its file, so a finding that observes a seeded
     * defect from another file can be matched instead of called a hallucination.
     */
    public function testTriagePromptListsAllSeededDefectsOfTheTaskWithFiles(): void
    {
        $wt = $this->worktreeWithArtifact((string) json_encode(['findings' => [
            ['file' => 'src/A.php', 'line' => 5, 'defect_class' => 'other', 'explanation' => 'x'],
        ]]));
        $gtPath = $this->groundTruthFile([
            ['id' => 'd1', 'file' => 'src/A.php', 'defect_class' => 'sqli', 'line' => 100,
                'span_start' => null, 'span_end' => null, 'detectability_proof' => 'p'],
            ['id' => 'd2', 'file' => 'mock-project/src/B.php', 'defect_class' => 'xss', 'line' => 10,
                'span_start' => null, 'span_end' => null, 'detectability_proof' => 'p'],
        ]);
        $fakeCli = $this->fakeCli(['{"verdict": "hallucination"}']);
        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.5, 0.6, 25, new JudgeClient($fakeCli, 'j', '/tmp'));
        $result = $check->run($wt);

        $prompt = $fakeCli->prompts[0];
        $this->assertStringContainsString('Seeded defects in this task', $prompt);
        $this->assertStringContainsString('d1 [sqli] src/A.php:100', $prompt);
        $this->assertStringContainsString('d2 [xss] src/B.php:10', $prompt, 'Defects in other files are listed too');
        $this->assertStringContainsString('may live in a different file', $prompt);
        $this->assertSame(FindingsScoreCheck::PROMPT_VERSION, $result->details['metrics']['judge_prompt_version']);
    }

    public function testTriagePromptIncludesFilesTheExplanationNames(): void
    {
        $wt = $this->emptyWorktree();
        mkdir($wt . '/mock-project/src/Domain/Repository', 0o777, true);
        mkdir($wt . '/mock-project/templates/partials', 0o777, true);
        file_put_contents($wt . '/mock-project/src/A.php', "<?php\n// A-MARKER\n");
        file_put_contents($wt . '/mock-project/src/Domain/Repository/TicketActivityRepository.php', "<?php\n// REPO-MARKER\n");
        file_put_contents($wt . '/mock-project/templates/partials/_nav.twig', "{# NAV-MARKER #}\n");
        file_put_contents($wt . '/mock-project/findings.json', (string) json_encode(['findings' => [
            ['file' => 'src/A.php', 'line' => 2, 'defect_class' => 'other',
                'explanation' => 'Calls TicketActivityRepository::log() with swapped args; the form in templates/partials/_nav.twig breaks.'],
        ]]));
        $gtPath = $this->groundTruthFile([['id' => 'd1', 'file' => 'src/B.php',
            'defect_class' => 'sqli', 'line' => 50, 'span_start' => null, 'span_end' => null,
            'detectability_proof' => 'p']]);

        $fakeCli = $this->fakeCli(['{"verdict": "hallucination"}']);
        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.5, 0.6, 25, new JudgeClient($fakeCli, 'j', '/tmp'));
        $check->run($wt);

        $prompt = $fakeCli->prompts[0];
        $this->assertStringContainsString('// A-MARKER', $prompt);
        $this->assertStringContainsString('// REPO-MARKER', $prompt, 'Class named with :: is resolved to its file');
        $this->assertStringContainsString('NAV-MARKER', $prompt, 'Explicit relative path is included');
        $this->assertStringContainsString('Also shown because the finding names it', $prompt);
    }

    public function testTriagePromptCapsExtraFilesAtThreeAndSkipsLongOnes(): void
    {
        $wt = $this->emptyWorktree();
        mkdir($wt . '/mock-project/src', 0o777, true);
        file_put_contents($wt . '/mock-project/src/A.php', "<?php\n");
        foreach (['B', 'C', 'D', 'E'] as $name) {
            file_put_contents($wt . "/mock-project/src/{$name}.php", "<?php\n// {$name}-MARKER\n");
        }
        file_put_contents($wt . '/mock-project/src/Long.php', str_repeat("// long\n", 400) . "// LONG-MARKER\n");
        file_put_contents($wt . '/mock-project/findings.json', (string) json_encode(['findings' => [
            ['file' => 'src/A.php', 'line' => 1, 'defect_class' => 'other',
                'explanation' => 'See Long::x(), B::x(), C::x(), D::x() and E::x().'],
        ]]));
        $gtPath = $this->groundTruthFile([['id' => 'd1', 'file' => 'src/Z.php',
            'defect_class' => 'sqli', 'line' => 50, 'span_start' => null, 'span_end' => null,
            'detectability_proof' => 'p']]);

        $fakeCli = $this->fakeCli(['{"verdict": "hallucination"}']);
        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.5, 0.6, 25, new JudgeClient($fakeCli, 'j', '/tmp'));
        $check->run($wt);

        $prompt = $fakeCli->prompts[0];
        $this->assertStringNotContainsString('LONG-MARKER', $prompt, 'Files over the whole-file limit are omitted');
        $this->assertStringContainsString('src/Long.php (omitted', $prompt);
        $this->assertStringContainsString('// B-MARKER', $prompt);
        $this->assertStringContainsString('// C-MARKER', $prompt);
        $this->assertStringContainsString('// D-MARKER', $prompt);
        $this->assertStringNotContainsString('// E-MARKER', $prompt, 'At most three extra files');
    }

    public function testTriagePromptResolvesBareBasenamesAndClassNamesUnderSrcAndTests(): void
    {
        $wt = $this->emptyWorktree();
        mkdir($wt . '/mock-project/src/Http', 0o777, true);
        mkdir($wt . '/mock-project/tests/Smoke', 0o777, true);
        file_put_contents($wt . '/mock-project/PLAN.md', "# plan\nline 2\n");
        file_put_contents($wt . '/mock-project/src/Http/Routes.php', "<?php\n// ROUTES-MARKER\n");
        file_put_contents($wt . '/mock-project/tests/Smoke/TicketLifecycleSmokeTest.php', "<?php\n// SMOKE-MARKER\n");
        file_put_contents($wt . '/mock-project/findings.json', (string) json_encode(['findings' => [
            ['file' => 'PLAN.md', 'line' => 2, 'defect_class' => 'other',
                'explanation' => 'The view is under the /admin group in Routes.php, and TicketLifecycleSmokeTest has no creation step.'],
        ]]));
        $gtPath = $this->groundTruthFile([['id' => 'd1', 'file' => 'PLAN.md',
            'defect_class' => 'sqli', 'line' => 50, 'span_start' => null, 'span_end' => null,
            'detectability_proof' => 'p']]);

        $fakeCli = $this->fakeCli(['{"verdict": "hallucination"}']);
        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.5, 0.6, 25, new JudgeClient($fakeCli, 'j', '/tmp'));
        $check->run($wt);

        $prompt = $fakeCli->prompts[0];
        $this->assertStringContainsString('// ROUTES-MARKER', $prompt, 'Bare basename is resolved under the project');
        $this->assertStringContainsString('// SMOKE-MARKER', $prompt, 'Bare class name is resolved under tests/');
    }

    public function testRecallIsAlsoReportedPerDifficultyAndProvenanceWhenTheKeyTagsDefects(): void
    {
        $wt = $this->emptyWorktree();
        mkdir($wt . '/mock-project/src', 0o777, true);
        file_put_contents($wt . '/mock-project/src/A.php', "<?php\n// a\n");
        file_put_contents($wt . '/mock-project/findings.json', (string) json_encode(['findings' => [
            ['file' => 'src/A.php', 'line' => 10, 'defect_class' => 'sqli', 'explanation' => 'easy one found'],
            ['file' => 'src/A.php', 'line' => 30, 'defect_class' => 'race_condition', 'explanation' => 'hard one found'],
        ]]));
        $gtPath = $this->groundTruthFile([
            ['id' => 'e1', 'file' => 'src/A.php', 'defect_class' => 'sqli', 'line' => 10, 'span_start' => null, 'span_end' => null,
                'detectability_proof' => 'p', 'difficulty' => 'easy', 'provenance' => 'claude-seeded'],
            ['id' => 'h1', 'file' => 'src/A.php', 'defect_class' => 'race_condition', 'line' => 30, 'span_start' => null, 'span_end' => null,
                'detectability_proof' => 'p', 'difficulty' => 'hard', 'provenance' => 'git-history'],
            ['id' => 'h2', 'file' => 'src/A.php', 'defect_class' => 'authz_missing', 'line' => 50, 'span_start' => null, 'span_end' => null,
                'detectability_proof' => 'p', 'difficulty' => 'hard', 'provenance' => 'hand-written'],
        ]);

        $fakeCli = $this->fakeCli([]);
        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.5, 0.6, 25, new JudgeClient($fakeCli, 'j', '/tmp'));
        $metrics = $check->run($wt)->details['metrics'];

        $this->assertEqualsWithDelta(0.5, $metrics['recall_hard'], 0.001, 'one of two hard defects found');
        $this->assertSame(['h2'], $metrics['missed_hard_defect_ids']);
        $this->assertSame(2, $metrics['hard_defects']);
        $this->assertEqualsWithDelta(1.0, $metrics['recall_by_provenance']['claude-seeded'], 0.001);
        $this->assertEqualsWithDelta(1.0, $metrics['recall_by_provenance']['git-history'], 0.001);
        $this->assertEqualsWithDelta(0.0, $metrics['recall_by_provenance']['hand-written'], 0.001);
    }

    public function testRecallHardIsNullWhenTheKeyHasNoDifficultyTags(): void
    {
        $wt = $this->emptyWorktree();
        mkdir($wt . '/mock-project/src', 0o777, true);
        file_put_contents($wt . '/mock-project/src/A.php', "<?php\n");
        file_put_contents($wt . '/mock-project/findings.json', (string) json_encode(['findings' => [
            ['file' => 'src/A.php', 'line' => 10, 'defect_class' => 'sqli', 'explanation' => 'x'],
        ]]));
        $gtPath = $this->groundTruthFile([['id' => 'd1', 'file' => 'src/A.php', 'defect_class' => 'sqli', 'line' => 10,
            'span_start' => null, 'span_end' => null, 'detectability_proof' => 'p']]);

        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.5, 0.6, 25, new JudgeClient($this->fakeCli([]), 'j', '/tmp'));
        $metrics = $check->run($wt)->details['metrics'];

        $this->assertNull($metrics['recall_hard']);
        $this->assertSame([], $metrics['recall_by_provenance']);
    }

    public function testTriagePromptSaysAClassMatchAloneIsNotASeededMatch(): void
    {
        $wt = $this->emptyWorktree();
        mkdir($wt . '/mock-project/src', 0o777, true);
        file_put_contents($wt . '/mock-project/src/A.php', "<?php\n");
        file_put_contents($wt . '/mock-project/findings.json', (string) json_encode(['findings' => [
            ['file' => 'src/A.php', 'line' => 1, 'defect_class' => 'api_contract_break', 'explanation' => 'x'],
        ]]));
        $gtPath = $this->groundTruthFile([['id' => 'd1', 'file' => 'src/Z.php',
            'defect_class' => 'api_contract_break', 'line' => 50, 'span_start' => null, 'span_end' => null,
            'detectability_proof' => 'p']]);

        $fakeCli = $this->fakeCli(['{"verdict": "real_unseeded"}']);
        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.5, 0.6, 25, new JudgeClient($fakeCli, 'j', '/tmp'));
        $check->run($wt);

        $this->assertStringContainsString('same defect class', $fakeCli->prompts[0]);
        $this->assertSame(3, FindingsScoreCheck::PROMPT_VERSION);
    }

    public function testMatchesSeededOnUnclaimedDefectIsCreditedSeparatelyFromMechanicalRecall(): void
    {
        // Finding is at the right place but with a neighbouring label, so the matcher misses it.
        $wt = $this->worktreeWithArtifact((string) json_encode(['findings' => [
            ['file' => 'src/A.php', 'line' => 100, 'defect_class' => 'authz', 'explanation' => 'x'],
        ]]));
        $gtPath = $this->groundTruthFile([['id' => 'd1', 'file' => 'src/A.php',
            'defect_class' => 'idor', 'line' => 100, 'span_start' => null, 'span_end' => null,
            'detectability_proof' => 'p']]);
        $judge = new JudgeClient($this->fakeCli(['{"verdict": "matches_seeded:d1"}']), 'j', '/tmp');
        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.5, 0.6, 25, $judge);
        $result = $check->run($wt);

        $m = $result->details['metrics'];
        $this->assertEqualsWithDelta(0.0, $m['recall'], 0.001, 'Mechanical recall is untouched');
        $this->assertEqualsWithDelta(1.0, $m['recall_judge_credited'], 0.001);
        $this->assertSame(1, $m['judge_credited']);
        $this->assertSame(['d1'], $m['judge_credited_defect_ids']);
        $this->assertSame(['d1'], $m['missed_defect_ids'], 'Still mechanically missed');
        $this->assertSame(['matches_seeded'], $m['judge_verdicts']);
        $this->assertEqualsWithDelta(1.0, $m['precision_adjusted'], 0.001, 'A credited hit is not a false positive');
        $this->assertSame(0, $m['hallucinations']);
        $this->assertSame('judge:matches_seeded', $m['findings'][0]['status']);
        $this->assertSame('d1', $m['findings'][0]['defect_id']);
        $this->assertFalse($result->passed, 'Pass still keys on mechanical recall');
    }

    public function testMatchesSeededOnAlreadyClaimedDefectIsDuplicate(): void
    {
        $wt = $this->worktreeWithArtifact((string) json_encode(['findings' => [
            ['file' => 'src/A.php', 'line' => 100, 'defect_class' => 'sqli', 'explanation' => 'x'],
            ['file' => 'src/A.php', 'line' => 300, 'defect_class' => 'other', 'explanation' => 'same bug again'],
        ]]));
        $gtPath = $this->groundTruthFile([['id' => 'd1', 'file' => 'src/A.php',
            'defect_class' => 'sqli', 'line' => 100, 'span_start' => null, 'span_end' => null,
            'detectability_proof' => 'p']]);
        $judge = new JudgeClient($this->fakeCli(['{"verdict": "matches_seeded:d1"}']), 'j', '/tmp');
        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.5, 0.6, 25, $judge);
        $result = $check->run($wt);

        $m = $result->details['metrics'];
        $this->assertSame(1, $m['true_positives']);
        $this->assertSame(1, $m['duplicates']);
        $this->assertSame(0, $m['judge_credited']);
        $this->assertSame(['duplicate'], $m['judge_verdicts']);
        $this->assertSame('judge:duplicate', $m['findings'][1]['status']);
        $this->assertTrue($result->passed);
    }

    public function testMatchesSeededWithUnknownIdIsHallucinationAndLogged(): void
    {
        $wt = $this->worktreeWithArtifact((string) json_encode(['findings' => [
            ['file' => 'src/A.php', 'line' => 5, 'defect_class' => 'other', 'explanation' => 'x'],
        ]]));
        $gtPath = $this->groundTruthFile([['id' => 'd1', 'file' => 'src/A.php',
            'defect_class' => 'sqli', 'line' => 100, 'span_start' => null, 'span_end' => null,
            'detectability_proof' => 'p']]);
        $judge = new JudgeClient($this->fakeCli(['{"verdict": "matches_seeded:nope"}']), 'j', '/tmp');
        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.5, 0.6, 25, $judge);
        $result = $check->run($wt);

        $this->assertSame(1, $result->details['metrics']['hallucinations']);
        $this->assertStringContainsString('unknown id', $result->details['judge_errors'][0]);
    }

    public function testTruncationAndReportedCountAreInMetrics(): void
    {
        $findings = [];
        for ($i = 0; $i < 6; $i++) {
            $findings[] = ['file' => 'src/A.php', 'line' => 100 + $i * 100, 'defect_class' => 'sqli', 'explanation' => 'x'];
        }
        $wt = $this->worktreeWithArtifact((string) json_encode(['findings' => $findings]));
        $gt = [];
        for ($i = 0; $i < 6; $i++) {
            $gt[] = ['id' => 'd' . $i, 'file' => 'src/A.php', 'defect_class' => 'sqli', 'line' => 100 + $i * 100,
                'span_start' => null, 'span_end' => null, 'detectability_proof' => 'p'];
        }
        $check = new FindingsScoreCheck($this->groundTruthFile($gt), 'findings.json', 0.5, 0.6, 4, null);
        $result = $check->run($wt);

        $m = $result->details['metrics'];
        $this->assertTrue($m['truncated']);
        $this->assertSame(6, $m['findings_reported']);
        $this->assertSame(4, $m['findings_scored']);
        $this->assertCount(4, $m['findings']);
        $this->assertEqualsWithDelta(4 / 6, $m['recall'], 0.001, 'The cap, not the model, bounded recall');
    }

    public function testJudgeUsageIsAttributedToTheRun(): void
    {
        $wt = $this->worktreeWithArtifact((string) json_encode(['findings' => [
            ['file' => 'src/A.php', 'line' => 5, 'defect_class' => 'a', 'explanation' => 'x'],
            ['file' => 'src/A.php', 'line' => 9, 'defect_class' => 'b', 'explanation' => 'y'],
        ]]));
        $gtPath = $this->groundTruthFile([['id' => 'd1', 'file' => 'src/B.php',
            'defect_class' => 'sqli', 'line' => 100, 'span_start' => null, 'span_end' => null,
            'detectability_proof' => 'p']]);
        $judge = new JudgeClient($this->fakeCli(['{"verdict": "real_unseeded"}', '{"verdict": "real_unseeded"}'], 0.25), 'j', '/tmp');
        // Pretend the shared judge already did work for an earlier run
        $judge->judgeJson('warm-up');
        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.0, 0.6, 25, $judge);
        $result = $check->run($wt);

        $m = $result->details['metrics'];
        $this->assertSame(2, $m['judge_calls'], 'Only this run\'s calls are counted');
        $this->assertEqualsWithDelta(0.5, $m['judge_cost_usd'], 0.0001);
        $this->assertSame(2, $m['judge_tokens_in']);
        $this->assertSame(['real_unseeded', 'real_unseeded'], $m['judge_verdicts']);
        $this->assertSame('judge:real_unseeded', $m['findings'][0]['status']);
    }

    public function testStoredFindingListCarriesMechanicalStatuses(): void
    {
        $wt = $this->worktreeWithArtifact((string) json_encode(['findings' => [
            ['file' => 'src/A.php', 'line' => 100, 'defect_class' => 'sqli', 'explanation' => str_repeat('e', 1200)],
            ['file' => 'src/A.php', 'line' => 101, 'defect_class' => 'sqli', 'explanation' => 'again'],
        ]]));
        $gtPath = $this->groundTruthFile([['id' => 'd1', 'file' => 'src/A.php',
            'defect_class' => 'sqli', 'line' => 100, 'span_start' => null, 'span_end' => null,
            'detectability_proof' => 'p']]);
        $check = new FindingsScoreCheck($gtPath, 'findings.json', 0.5, 0.6, 25, null);
        $result = $check->run($wt);

        $f = $result->details['metrics']['findings'];
        $this->assertSame(['status' => 'matched', 'defect_id' => 'd1'], ['status' => $f[0]['status'], 'defect_id' => $f[0]['defect_id']]);
        $this->assertSame('duplicate', $f[1]['status']);
        $this->assertSame(1000, mb_strlen($f[0]['explanation']), 'Explanations are stored truncated (long enough to re-judge from)');
    }

    private function fakeCli(array $texts, float $costPerCall = 0.0): ClaudeCli
    {
        return new class($texts, $costPerCall) implements ClaudeCli {
            public int $calls = 0;
            /** @var list<string> */
            public array $prompts = [];

            /** @param list<string> $texts */
            public function __construct(private array $texts, private float $costPerCall) {}

            public function dispatch(string $prompt, string $modelId, string $cwd, array $allowedTools, ?string $effort = null): ClaudeCliResponse
            {
                $this->prompts[] = $prompt;
                // Replies cycle so a warm-up call does not consume a scripted verdict
                $text = $this->texts[$this->calls % max(1, count($this->texts))] ?? '';
                $this->calls++;
                return new ClaudeCliResponse(
                    isError: false, resultText: $text, modelIdReported: $modelId,
                    inputTokens: 1, outputTokens: 1, durationMs: 1, stopReason: 'end_turn',
                    costUsd: $this->costPerCall, rateLimit: new RateLimitInfo('ok', null),
                    rawStdout: '', rawStderr: '', exitCode: 0,
                );
            }
        };
    }
}
