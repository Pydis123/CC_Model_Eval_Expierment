<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Dispatch\Ollama;

use LlmDispatch\Runner\Dispatch\Ollama\ReviewToolbox;
use LlmDispatch\Runner\Support\ProcessExecutor;
use PHPUnit\Framework\TestCase;

final class ReviewToolboxTest extends TestCase
{
    private string $base;
    private string $root;

    protected function setUp(): void
    {
        $this->base = (string) realpath(sys_get_temp_dir()) . '/toolbox_' . bin2hex(random_bytes(4));
        $this->root = $this->base . '/project';
        mkdir($this->root . '/src/Http', 0777, true);
        mkdir($this->root . '/vendor/lib', 0777, true);
        file_put_contents($this->root . '/src/Http/Login.php', "<?php\nfunction login() {\n    return md5(\$_POST['pw']);\n}\n");
        file_put_contents($this->root . '/src/Kernel.php', "<?php\n// boot\n");
        file_put_contents($this->root . '/vendor/lib/Lib.php', "<?php\nfunction md5ish() {}\n");
        file_put_contents($this->base . '/secret.txt', 'TOP-SECRET');
    }

    protected function tearDown(): void
    {
        (new ProcessExecutor())->exec(sys_get_temp_dir(), ['rm', '-rf', $this->base]);
    }

    private function toolbox(): ReviewToolbox
    {
        return new ReviewToolbox($this->root, new ProcessExecutor(), ['findings.json']);
    }

    public function testReadFileReturnsNumberedLines(): void
    {
        $out = $this->toolbox()->call('read_file', ['path' => 'src/Kernel.php']);

        $this->assertSame("1\t<?php\n2\t// boot\n", $out);
    }

    public function testReadFileHonoursTheLineWindowAndSaysWhatIsLeft(): void
    {
        $out = $this->toolbox()->call('read_file', ['path' => 'src/Http/Login.php', 'start_line' => 2, 'max_lines' => 2]);

        $this->assertSame(
            "2\tfunction login() {\n3\t    return md5(\$_POST['pw']);\n[lines 2-3 of 4; call read_file again with start_line=4 for more]\n",
            $out,
        );
    }

    public function testReadFileRefusesAPathThatClimbsOutOfTheProject(): void
    {
        $out = $this->toolbox()->call('read_file', ['path' => '../secret.txt']);

        $this->assertSame('ERROR: path is outside the project: ../secret.txt', $out);
    }

    public function testReadFileRefusesASymlinkThatLeavesTheProject(): void
    {
        symlink($this->base . '/secret.txt', $this->root . '/notes.txt');

        $out = $this->toolbox()->call('read_file', ['path' => 'notes.txt']);

        $this->assertSame('ERROR: path is outside the project: notes.txt', $out);
    }

    public function testReadFileRefusesAnAbsolutePathOutsideTheProject(): void
    {
        $out = $this->toolbox()->call('read_file', ['path' => $this->base . '/secret.txt']);

        $this->assertStringStartsWith('ERROR: path is outside the project', $out);
    }

    public function testReadFileReportsAMissingFile(): void
    {
        $out = $this->toolbox()->call('read_file', ['path' => 'src/Nope.php']);

        $this->assertSame('ERROR: no such file: src/Nope.php', $out);
    }

    public function testListFilesMarksDirectories(): void
    {
        $out = $this->toolbox()->call('list_files', ['path' => 'src']);

        $this->assertSame("src/Http/\nsrc/Kernel.php\n", $out);
    }

    public function testRecursiveListingLeavesOutDependencyAndGitDirectories(): void
    {
        mkdir($this->root . '/.git');
        file_put_contents($this->root . '/.git/HEAD', 'ref');

        $out = $this->toolbox()->call('list_files', ['path' => '.', 'recursive' => true]);

        $this->assertSame(
            "src/Http/Login.php\nsrc/Kernel.php\n[vendor/ and .git/ are left out; list them by path to see them]\n",
            $out,
        );
    }

    public function testSearchReturnsPathLineAndText(): void
    {
        $out = $this->toolbox()->call('search', ['pattern' => 'md5\(']);

        $this->assertSame("src/Http/Login.php:3:     return md5(\$_POST['pw']);\n", $out);
    }

    public function testSearchCanBeScopedToADependencyDirectory(): void
    {
        $out = $this->toolbox()->call('search', ['pattern' => 'md5', 'path' => 'vendor']);

        $this->assertSame("vendor/lib/Lib.php:2: function md5ish() {}\n", $out);
    }

    public function testSearchReportsAnInvalidPattern(): void
    {
        $out = $this->toolbox()->call('search', ['pattern' => '(unclosed']);

        $this->assertStringStartsWith('ERROR: invalid regular expression', $out);
    }

    public function testSearchSaysWhenNothingMatches(): void
    {
        $out = $this->toolbox()->call('search', ['pattern' => 'sha256']);

        $this->assertSame("[no matches]\n", $out);
    }

    public function testSearchDoesNotReadThroughASymlinkOutOfTheProject(): void
    {
        symlink($this->base . '/secret.txt', $this->root . '/src/notes.txt');

        $out = $this->toolbox()->call('search', ['pattern' => 'TOP-SECRET']);

        $this->assertSame("[no matches]\n", $out);
    }

    public function testOversizedResultIsCutWithANotice(): void
    {
        file_put_contents($this->root . '/big.txt', str_repeat(str_repeat('x', 200) . "\n", 500));

        $out = $this->toolbox()->call('read_file', ['path' => 'big.txt']);

        $this->assertStringEndsWith("\n[output cut at 60000 characters; narrow the request]\n", $out);
    }

    public function testWriteFileCreatesTheAllowedOutputFile(): void
    {
        $this->toolbox()->call('write_file', ['path' => 'findings.json', 'content' => '{"findings": []}']);

        $this->assertSame('{"findings": []}', file_get_contents($this->root . '/findings.json'));
    }

    /**
     * A model asked for a JSON file often passes the document itself as the
     * argument instead of a string holding it. The intent is unambiguous.
     */
    public function testWriteFileWritesStructuredContentAsJson(): void
    {
        $this->toolbox()->call('write_file', ['path' => 'findings.json', 'content' => ['findings' => [['file' => 'src/a.php', 'line' => 3]]]]);

        $this->assertSame(
            ['findings' => [['file' => 'src/a.php', 'line' => 3]]],
            json_decode((string) file_get_contents($this->root . '/findings.json'), true),
        );
    }

    public function testToolboxCountsWritesWhoseContentWasNotAString(): void
    {
        $toolbox = $this->toolbox();
        $toolbox->call('write_file', ['path' => 'findings.json', 'content' => '{"findings": []}']);
        $toolbox->call('write_file', ['path' => 'findings.json', 'content' => ['findings' => []]]);

        $this->assertSame(1, $toolbox->structuredWrites());
    }

    /**
     * A model that writes JSON inside a JSON string under-escapes it now and
     * then and cannot check the file itself (it has no shell). The parser's
     * verdict is the one signal the loop can give; the file is not written,
     * so what the evaluator finds is always something the model got accepted.
     */
    public function testWriteFileRefusesAJsonOutputFileThatDoesNotParse(): void
    {
        $toolbox = $this->toolbox();

        $out = $toolbox->call('write_file', ['path' => 'findings.json', 'content' => "{\"findings\": [{\"explanation\": \"line one\nline two\"}]}"]);

        $this->assertSame(
            [
                'ERROR: findings.json was not written: its content is not valid JSON (Control character error, possibly incorrectly encoded). Inside a string value write a line break as \n and a double quote as \", or pass content as a JSON object instead of a string. Then call write_file again.',
                false,
                false,
                1,
            ],
            [$out, file_exists($this->root . '/findings.json'), $toolbox->hasWrittenOutput(), $toolbox->rejectedWrites()],
        );
    }

    public function testWriteFileRefusesAJsonOutputFileThatStopsMidDocument(): void
    {
        $out = $this->toolbox()->call('write_file', ['path' => 'findings.json', 'content' => '{"findings": [{"file": "src/a.php"']);

        $this->assertStringStartsWith('ERROR: findings.json was not written: its content is not valid JSON (Syntax error).', $out);
    }

    public function testWriteFileDoesNotParseAnOutputFileThatIsNotJson(): void
    {
        $toolbox = new ReviewToolbox($this->root, new ProcessExecutor(), ['notes.txt']);

        $out = $toolbox->call('write_file', ['path' => 'notes.txt', 'content' => '{not json']);

        $this->assertSame(['wrote notes.txt (9 bytes)', 0], [$out, $toolbox->rejectedWrites()]);
    }

    public function testWriteFileDefinitionSaysAJsonDocumentMayBePassedAsAnObject(): void
    {
        $write = array_values(array_filter(
            $this->toolbox()->definitions(),
            static fn(array $d): bool => $d['function']['name'] === 'write_file',
        ))[0];

        $this->assertSame(
            'Complete file content. For a .json file, the document itself may be passed here instead of a string holding it.',
            $write['function']['parameters']['properties']['content']['description'],
        );
    }

    public function testWriteFileRefusesAnyOtherPath(): void
    {
        $out = $this->toolbox()->call('write_file', ['path' => 'src/Kernel.php', 'content' => 'pwned']);

        $this->assertSame(
            ['ERROR: only these files can be written: findings.json', "<?php\n// boot\n"],
            [$out, file_get_contents($this->root . '/src/Kernel.php')],
        );
    }

    public function testWriteFileRefusesToWriteThroughASymlink(): void
    {
        symlink($this->base . '/secret.txt', $this->root . '/findings.json');

        $this->toolbox()->call('write_file', ['path' => 'findings.json', 'content' => 'overwritten']);

        $this->assertSame('TOP-SECRET', file_get_contents($this->base . '/secret.txt'));
    }

    public function testToolboxRemembersThatAnOutputFileWasWritten(): void
    {
        $toolbox = $this->toolbox();
        $before = $toolbox->hasWrittenOutput();
        $toolbox->call('write_file', ['path' => 'findings.json', 'content' => '{}']);

        $this->assertSame([false, true], [$before, $toolbox->hasWrittenOutput()]);
    }

    public function testGitDiffShowsTheChangeBetweenTwoRefs(): void
    {
        $this->initRepoWithTwoRefs();

        $out = $this->toolbox()->call('git_diff', ['range' => 'baseline..review-target']);

        $this->assertStringContainsString("-// boot\n+// boot twice\n", $out);
    }

    public function testGitDiffRefusesARangeThatIsAnOption(): void
    {
        $this->initRepoWithTwoRefs();

        $out = $this->toolbox()->call('git_diff', ['range' => '--output=' . $this->base . '/leak.txt']);

        $this->assertSame(
            ['ERROR: range must be a ref or <ref>..<ref>', false],
            [$out, file_exists($this->base . '/leak.txt')],
        );
    }

    public function testUnknownToolIsReportedToTheModel(): void
    {
        $out = $this->toolbox()->call('run_shell', ['command' => 'id']);

        $this->assertSame('ERROR: unknown tool: run_shell', $out);
    }

    public function testDefinitionsOfferTheReadToolsAndOneWriteTool(): void
    {
        $names = array_map(
            static fn(array $d): string => $d['function']['name'],
            $this->toolbox()->definitions(),
        );

        $this->assertSame(['list_files', 'read_file', 'search', 'git_diff', 'write_file'], $names);
    }

    private function initRepoWithTwoRefs(): void
    {
        $git = static fn(string $cwd, string ...$args) => (new ProcessExecutor())->exec(
            $cwd,
            ['git', '-c', 'user.name=t', '-c', 'user.email=t@local', '-c', 'commit.gpgsign=false', ...$args],
        );
        // The repository root is the parent of the project directory, as in a run export.
        $git($this->base, 'init', '-q');
        $git($this->base, 'add', 'project/src');
        $git($this->base, 'commit', '-q', '-m', 'baseline');
        $git($this->base, 'branch', 'baseline');
        file_put_contents($this->root . '/src/Kernel.php', "<?php\n// boot twice\n");
        $git($this->base, 'commit', '-q', '-am', 'review-target');
        $git($this->base, 'branch', 'review-target');
    }
}
