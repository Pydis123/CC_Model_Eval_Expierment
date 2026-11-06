<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Integration\Dispatch;

use LlmDispatch\Runner\Dispatch\Sandbox\SeatbeltSandbox;
use LlmDispatch\Runner\Support\ProcessExecutor;
use LlmDispatch\Runner\Support\ProcessResult;
use PHPUnit\Framework\TestCase;

/**
 * Runs real commands under the real macOS sandbox. The layout mirrors a
 * reviewer run: a run directory the agent may write, a "home" it must not
 * read, the agent CLI's own directory inside that home, and somewhere else
 * on disk it must not write.
 */
final class SeatbeltSandboxTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        if (PHP_OS_FAMILY !== 'Darwin' || !is_executable(SeatbeltSandbox::BINARY)) {
            $this->markTestSkipped('needs macOS sandbox-exec');
        }
        // Not resolved on purpose: the temp dir is reached through a symlink on macOS,
        // which is how the run directory reaches the sandbox in production too.
        $this->base = sys_get_temp_dir() . '/seatbelt_' . bin2hex(random_bytes(4));
        mkdir($this->base . '/run', 0777, true);
        mkdir($this->base . '/home/.agent-cli', 0777, true);
        mkdir($this->base . '/elsewhere', 0777, true);
        file_put_contents($this->base . '/run/code.php', 'CODE');
        file_put_contents($this->base . '/home/id_rsa', 'CANARY-SECRET');
        file_put_contents($this->base . '/home/.agent-cli/config.toml', 'OWN-CONFIG');
    }

    protected function tearDown(): void
    {
        if (isset($this->base)) {
            (new ProcessExecutor())->exec(sys_get_temp_dir(), ['rm', '-rf', $this->base]);
        }
    }

    private function sandboxed(string $shell): ProcessResult
    {
        $sandbox = new SeatbeltSandbox(
            deniedReadPaths: [$this->base . '/home'],
            allowedReadPaths: [$this->base . '/home/.agent-cli'],
            writablePaths: [$this->base . '/home/.agent-cli'],
        );

        return (new ProcessExecutor())->exec($this->base . '/run', $sandbox->wrap(['/bin/sh', '-c', $shell], $this->base . '/run'));
    }

    public function testCommandCanWriteInsideTheRunDirectory(): void
    {
        $this->sandboxed('echo "[]" > findings.json');

        $this->assertSame("[]\n", file_get_contents($this->base . '/run/findings.json'));
    }

    public function testCommandCannotWriteOutsideTheRunDirectory(): void
    {
        $this->sandboxed('echo pwned > ' . escapeshellarg($this->base . '/elsewhere/file.txt'));

        $this->assertFileDoesNotExist($this->base . '/elsewhere/file.txt');
    }

    public function testTheSameWriteSucceedsWithoutTheSandbox(): void
    {
        // The control for the test above: the command itself is able to write there.
        (new ProcessExecutor())->exec($this->base . '/run', ['/bin/sh', '-c', 'echo pwned > ' . escapeshellarg($this->base . '/elsewhere/file.txt')]);

        $this->assertFileExists($this->base . '/elsewhere/file.txt');
    }

    public function testCommandCannotDeleteOutsideTheRunDirectory(): void
    {
        $this->sandboxed('rm -f ' . escapeshellarg($this->base . '/home/id_rsa'));

        $this->assertFileExists($this->base . '/home/id_rsa');
    }

    public function testCommandCannotReadAFileUnderADeniedPath(): void
    {
        $result = $this->sandboxed('cat ' . escapeshellarg($this->base . '/home/id_rsa'));

        $this->assertSame(['', true], [$result->stdout, $result->exitCode !== 0]);
    }

    public function testCommandCannotListADeniedDirectory(): void
    {
        $result = $this->sandboxed('ls ' . escapeshellarg($this->base . '/home'));

        $this->assertSame('', $result->stdout);
    }

    public function testCommandCannotReadADeniedFileThroughASymlinkInTheRunDirectory(): void
    {
        symlink($this->base . '/home/id_rsa', $this->base . '/run/link');

        $result = $this->sandboxed('cat link');

        $this->assertSame('', $result->stdout);
    }

    public function testCommandCanReadTheRunDirectory(): void
    {
        $this->assertSame('CODE', $this->sandboxed('cat code.php')->stdout);
    }

    public function testCommandCanReadAnAllowedPathInsideADeniedOne(): void
    {
        $result = $this->sandboxed('cat ' . escapeshellarg($this->base . '/home/.agent-cli/config.toml'));

        $this->assertSame('OWN-CONFIG', $result->stdout);
    }

    public function testCommandCanWriteAnExtraWritablePath(): void
    {
        $this->sandboxed('echo session > ' . escapeshellarg($this->base . '/home/.agent-cli/session.log'));

        $this->assertFileExists($this->base . '/home/.agent-cli/session.log');
    }

    public function testProfileEscapesQuotesInPaths(): void
    {
        $sandbox = new SeatbeltSandbox(deniedReadPaths: ['/odd"path'], allowedReadPaths: [], writablePaths: []);

        $this->assertStringContainsString('(subpath "/odd\"path")', $sandbox->profile($this->base . '/run'));
    }
}
