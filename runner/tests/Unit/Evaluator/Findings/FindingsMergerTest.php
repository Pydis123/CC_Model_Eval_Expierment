<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Evaluator\Findings;

use LlmDispatch\Runner\Evaluator\Findings\FindingsMerger;
use PHPUnit\Framework\TestCase;

final class FindingsMergerTest extends TestCase
{
    public function testMergesFindingsOnTheSameFileWithinTheLineWindowAndKeepsTheFirst(): void
    {
        $runA = [
            ['file' => 'src/A.php', 'line' => 40, 'defect_class' => 'sqli', 'explanation' => 'a1'],
            ['file' => 'src/B.php', 'line' => 10, 'defect_class' => 'xss', 'explanation' => 'a2'],
        ];
        $runB = [
            ['file' => 'mock-project/src/A.php', 'line' => 52, 'defect_class' => 'sqli', 'explanation' => 'b1'],
            ['file' => 'src/C.php', 'line' => 5, 'defect_class' => 'idor', 'explanation' => 'b2'],
        ];

        $merged = (new FindingsMerger(15))->merge([$runA, $runB]);

        $this->assertCount(3, $merged, 'A.php:40 and A.php:52 collapse (12 lines apart, same file); B and C are distinct');
        $this->assertSame('a1', $merged[0]['explanation'], 'the first run\'s wording is kept');
        $this->assertSame(2, $merged[0]['sources'], 'the merged finding records how many runs reported it');
        $this->assertSame(1, $merged[1]['sources']);
    }

    public function testDoesNotMergeAcrossFilesOrBeyondTheWindow(): void
    {
        $runA = [['file' => 'src/A.php', 'line' => 40, 'defect_class' => 'sqli', 'explanation' => 'a']];
        $runB = [
            ['file' => 'src/A.php', 'line' => 56, 'defect_class' => 'sqli', 'explanation' => 'b'],
            ['file' => 'src/D.php', 'line' => 40, 'defect_class' => 'sqli', 'explanation' => 'c'],
        ];

        $merged = (new FindingsMerger(15))->merge([$runA, $runB]);

        $this->assertCount(3, $merged, '16 lines apart is outside the window; another file never merges');
    }

    public function testKeepsDifferentClassesApartByDefaultAndMergesThemOnlyWhenAsked(): void
    {
        $runA = [['file' => 'src/A.php', 'line' => 40, 'defect_class' => 'sqli', 'explanation' => 'a']];
        $runB = [['file' => 'src/A.php', 'line' => 41, 'defect_class' => 'other', 'explanation' => 'b']];

        $this->assertCount(2, (new FindingsMerger(15))->merge([$runA, $runB]),
            'adjacent seeded defects of different classes must survive the union');
        $this->assertCount(1, (new FindingsMerger(15, requireSameClass: false))->merge([$runA, $runB]));
        $this->assertSame('file+class+line±15', (new FindingsMerger(15))->rule());
    }
}
