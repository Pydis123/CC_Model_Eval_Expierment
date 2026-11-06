<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Dispatch\Sandbox;

/**
 * Wraps a command in the macOS sandbox (`sandbox-exec`) for agent CLIs that
 * approve their own tool calls and have no read-only mode. Inside it the
 * command and everything it starts can write only to the run directory and
 * the named writable paths, and cannot read the denied paths, so a write
 * cannot damage anything and there is no secret to read.
 *
 * The profile allows everything else (network, process execution, reading
 * system files): the agent must still be able to run and reach its service.
 * Later rules override earlier ones, so an allowed path may sit inside a
 * denied one (the CLI's own directory inside the user's home).
 */
final class SeatbeltSandbox
{
    public const BINARY = '/usr/bin/sandbox-exec';

    /**
     * @param list<string> $deniedReadPaths directories whose content must not be readable
     * @param list<string> $allowedReadPaths exceptions inside the denied directories
     * @param list<string> $writablePaths directories writable besides the run directory
     */
    public function __construct(
        private readonly array $deniedReadPaths,
        private readonly array $allowedReadPaths,
        private readonly array $writablePaths,
    ) {}

    /**
     * @param list<string> $command
     * @return list<string>
     */
    public function wrap(array $command, string $runDirectory): array
    {
        return [self::BINARY, '-p', $this->profile($runDirectory), ...$command];
    }

    public function profile(string $runDirectory): string
    {
        return implode("\n", [
            '(version 1)',
            '(allow default)',
            '(deny file-write*)',
            '(allow file-write* (literal "/dev/null") (literal "/dev/tty")' . $this->subpaths([$runDirectory, ...$this->writablePaths]) . ')',
            // file-read-data, not file-read*: paths below a denied directory can still be resolved, not read or listed.
            '(deny file-read-data' . $this->subpaths($this->deniedReadPaths) . ')',
            '(allow file-read-data' . $this->subpaths([$runDirectory, ...$this->allowedReadPaths]) . ')',
        ]) . "\n";
    }

    /**
     * @param list<string> $paths
     */
    private function subpaths(array $paths): string
    {
        return implode('', array_map(
            // The sandbox matches resolved paths, so a path given through a symlink must be resolved first.
            static fn(string $path): string => ' (subpath "' . addcslashes(realpath($path) ?: $path, '"\\') . '")',
            $paths,
        ));
    }
}
