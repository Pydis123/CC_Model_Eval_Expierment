<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Evaluator\Findings;

use LlmDispatch\Runner\Evaluator\Findings\Finding;
use LlmDispatch\Runner\Evaluator\Findings\FindingsMatcher;
use LlmDispatch\Runner\Evaluator\Findings\GroundTruth;
use LlmDispatch\Runner\Evaluator\Findings\SeededDefect;
use PHPUnit\Framework\TestCase;

final class FindingsMatcherStatusTest extends TestCase
{
    public function testStatusesFollowInputOrderAndNameTheDefect(): void
    {
        $gt = new GroundTruth([
            new SeededDefect('d1', 'src/A.php', 'sqli', 100, null, null),
            new SeededDefect('d2', 'src/B.php', 'xss', 20, null, null),
        ]);
        $findings = [
            new Finding('src/A.php', 102, 'sqli', 'hit'),
            new Finding('src/C.php', 5, 'other', 'nothing here'),
            new Finding('src/A.php', 99, 'sqli', 'same again'),
        ];

        $outcome = (new FindingsMatcher())->match($findings, $gt);

        $this->assertSame([
            ['status' => 'matched', 'defect_id' => 'd1'],
            ['status' => 'unmatched', 'defect_id' => null],
            ['status' => 'duplicate', 'defect_id' => 'd1'],
        ], $outcome->findingStatuses);
        $this->assertSame(['d2'], $outcome->missedDefectIds);
    }

    public function testClassAgnosticModeMatchesOnFileAndLineOnly(): void
    {
        $gt = new GroundTruth([new SeededDefect('d1', 'src/A.php', 'idor', 100, null, null)]);
        $finding = [new Finding('src/A.php', 103, 'broken access control', 'free-text label')];

        $strict = (new FindingsMatcher())->match($finding, $gt);
        $loose = (new FindingsMatcher(requireClassMatch: false))->match($finding, $gt);

        $this->assertSame(0, $strict->truePositives, 'Default mode still requires the exact class');
        $this->assertSame(1, $loose->truePositives);
        $this->assertSame([], $loose->missedDefectIds);
    }

    public function testEmptyInputGivesEmptyStatuses(): void
    {
        $gt = new GroundTruth([new SeededDefect('d1', 'src/A.php', 'sqli', 100, null, null)]);
        $outcome = (new FindingsMatcher())->match([], $gt);
        $this->assertSame([], $outcome->findingStatuses);
    }
}
