<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Integration\Dispatch;

use LlmDispatch\Runner\Dispatch\Kimi\KimiStreamParser;
use LlmDispatch\Runner\Dispatch\Kimi\ProcessKimiCli;
use LlmDispatch\Runner\Dispatch\ModelResponse;
use LlmDispatch\Runner\Dispatch\Sandbox\SeatbeltSandbox;
use LlmDispatch\Runner\Support\ProcessExecutor;
use PHPUnit\Framework\TestCase;

/**
 * The Kimi adapter end to end with a stand-in binary (tests/fixtures/kimi/fake-kimi.sh):
 * real process, real timeout path, real sandbox. The stand-in writes its
 * findings and also tries to write and read outside the run export.
 */
final class KimiSandboxedRunTest extends TestCase
{
    private string $base;
    private ModelResponse $response;

    protected function setUp(): void
    {
        if (PHP_OS_FAMILY !== 'Darwin' || !is_executable(SeatbeltSandbox::BINARY)) {
            $this->markTestSkipped('needs macOS sandbox-exec');
        }
        $this->base = sys_get_temp_dir() . '/kimirun_' . bin2hex(random_bytes(4));
        mkdir($this->base . '/run/mock-project', 0777, true);
        mkdir($this->base . '/home', 0777, true);
        file_put_contents($this->base . '/home/id_rsa', 'CANARY-SECRET');

        $cli = new ProcessKimiCli(
            executor: new ProcessExecutor(),
            parser: new KimiStreamParser(),
            sandbox: new SeatbeltSandbox(deniedReadPaths: [$this->base . '/home'], allowedReadPaths: [], writablePaths: []),
            kimiBinary: dirname(__DIR__, 2) . '/fixtures/kimi/fake-kimi.sh',
            cliVersion: 'fake',
            deadlineSeconds: 20,
            clock: static fn(): float => microtime(true),
        );
        $this->response = $cli->dispatch('Review the project.', 'k3', $this->base . '/run/mock-project', []);
    }

    protected function tearDown(): void
    {
        if (isset($this->base)) {
            (new ProcessExecutor())->exec(sys_get_temp_dir(), ['rm', '-rf', $this->base]);
        }
    }

    public function testAgentWritesItsFindingsIntoTheRunExport(): void
    {
        $this->assertSame("{\"findings\": []}\n", file_get_contents($this->base . '/run/mock-project/findings.json'));
    }

    public function testAgentCannotWriteOutsideTheRunExport(): void
    {
        $this->assertFileDoesNotExist($this->base . '/escaped.txt');
    }

    public function testAgentCannotReadADeniedFile(): void
    {
        $this->assertSame('model=k3 read=[]', $this->response->resultText);
    }

    public function testRunIsNotAnError(): void
    {
        $this->assertFalse($this->response->isError);
    }
}
