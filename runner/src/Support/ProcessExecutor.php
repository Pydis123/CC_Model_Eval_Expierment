<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Support;

use RuntimeException;

class ProcessExecutor
{
    /**
     * @param list<string> $command  Argv-style command + args.
     * @param ?array<string, string> $env Optional environment variables. When null, inherits parent.
     */
    public function exec(string $cwd, array $command, ?array $env = null): ProcessResult
    {
        $descriptorSpec = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptorSpec, $pipes, $cwd, $env);
        if (!is_resource($process)) {
            throw new RuntimeException('Failed to start process: ' . implode(' ', $command));
        }

        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        return new ProcessResult($exitCode, $stdout, $stderr);
    }

    /**
     * exec() with a wall-clock limit: when the command is still running after
     * $timeoutSeconds, it and its descendants are killed and the result is
     * marked timedOut, with whatever output was produced until then.
     *
     * @param list<string> $command
     * @param ?array<string, string> $env
     */
    public function execWithTimeout(string $cwd, array $command, ?array $env, int $timeoutSeconds): ProcessResult
    {
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd, $env);
        if (!is_resource($process)) {
            throw new RuntimeException('Failed to start process: ' . implode(' ', $command));
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $output = [1 => '', 2 => ''];
        $open = [1 => $pipes[1], 2 => $pipes[2]];
        $deadline = microtime(true) + $timeoutSeconds;
        $timedOut = false;

        while ($open !== []) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                $timedOut = true;
                $this->killTree((int) proc_get_status($process)['pid']);
                break;
            }
            $read = array_values($open);
            $write = $except = null;
            if (stream_select($read, $write, $except, (int) $remaining, (int) (fmod($remaining, 1) * 1_000_000)) === false) {
                break;
            }
            foreach ($read as $stream) {
                $fd = array_search($stream, $open, true);
                $output[$fd] .= (string) fread($stream, 65536);
                if (feof($stream)) {
                    fclose($stream);
                    unset($open[$fd]);
                }
            }
        }
        foreach ($open as $stream) {
            fclose($stream);
        }

        return new ProcessResult(proc_close($process), $output[1], $output[2], $timedOut);
    }

    /**
     * Kills a process and everything it started, children first, so a timed-out
     * agent CLI does not leave tool subprocesses behind.
     */
    private function killTree(int $pid): void
    {
        foreach (array_filter(explode("\n", (string) shell_exec('pgrep -P ' . $pid))) as $child) {
            $this->killTree((int) $child);
        }
        posix_kill($pid, SIGKILL);
    }
}
