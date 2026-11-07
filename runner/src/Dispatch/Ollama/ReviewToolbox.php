<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Dispatch\Ollama;

use FilesystemIterator;
use LlmDispatch\Runner\Support\ProcessExecutor;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The tools a model without an agent CLI gets for a review run: list, read,
 * search and diff inside one project directory, plus writing the named output
 * files. There is no shell and no general write tool, so the reviewer is
 * read-only by construction; every path is resolved (symlinks included) and
 * refused when it leaves the project root.
 *
 * Tool errors are returned as text starting with "ERROR:" so the model can
 * correct itself, as an agent CLI does.
 */
final class ReviewToolbox
{
    private const MAX_LINES_PER_READ = 500;
    private const MAX_MATCHES = 100;
    private const MAX_LISTED = 1000;
    private const MAX_RESULT_CHARS = 60_000;
    private const MAX_SEARCHED_FILE_BYTES = 1_000_000;
    /** Left out of recursive listing and search unless named by path: dependencies and git internals. */
    private const SKIPPED_DIRS = ['vendor', '.git'];
    private const REF = '[A-Za-z0-9][A-Za-z0-9._\/~^-]*';

    private readonly string $root;
    private bool $wroteOutput = false;
    private int $structuredWrites = 0;
    private int $rejectedWrites = 0;

    /**
     * @param list<string> $writablePaths file names (relative to the root) write_file may create or replace
     */
    public function __construct(
        string $root,
        private readonly ProcessExecutor $executor,
        private readonly array $writablePaths,
    ) {
        $this->root = rtrim((string) realpath($root), '/');
    }

    public function hasWrittenOutput(): bool
    {
        return $this->wroteOutput;
    }

    /** Writes whose content arrived as a JSON document instead of a string holding one. */
    /** Writes of a .json output file refused because the content did not parse. */
    public function rejectedWrites(): int
    {
        return $this->rejectedWrites;
    }

    public function structuredWrites(): int
    {
        return $this->structuredWrites;
    }

    /**
     * @return list<array{type: string, function: array{name: string, description: string, parameters: array<string, mixed>}}>
     */
    public function definitions(): array
    {
        $tool = static fn(string $name, string $description, array $properties, array $required): array => [
            'type' => 'function',
            'function' => [
                'name' => $name,
                'description' => $description,
                'parameters' => ['type' => 'object', 'properties' => $properties, 'required' => $required],
            ],
        ];
        $path = static fn(string $description): array => ['type' => 'string', 'description' => $description];

        return [
            $tool('list_files', 'List a directory of the project. Directories end with "/".', [
                'path' => $path('Directory relative to the project root; "." is the root.'),
                'recursive' => ['type' => 'boolean', 'description' => 'List every file below the directory.'],
            ], []),
            $tool('read_file', 'Read a text file with line numbers, at most ' . self::MAX_LINES_PER_READ . ' lines per call.', [
                'path' => $path('File relative to the project root.'),
                'start_line' => ['type' => 'integer', 'description' => 'First line to return (default 1).'],
                'max_lines' => ['type' => 'integer', 'description' => 'Number of lines to return.'],
            ], ['path']),
            $tool('search', 'Search file contents with a regular expression (PCRE, case-sensitive). Returns path:line: text.', [
                'pattern' => ['type' => 'string', 'description' => 'Regular expression.'],
                'path' => $path('File or directory to search; default is the whole project.'),
            ], ['pattern']),
            $tool('git_diff', 'Show `git diff` for a ref or a range of the project repository.', [
                'range' => ['type' => 'string', 'description' => 'A ref, or <ref>..<ref>, for example baseline..review-target.'],
                'path' => $path('Limit the diff to this file or directory.'),
            ], ['range']),
            $tool('write_file', 'Create or replace an output file. Only these names are accepted: ' . implode(', ', $this->writablePaths) . '.', [
                'path' => $path('File name.'),
                'content' => ['type' => 'string', 'description' => 'Complete file content. For a .json file, the document itself may be passed here instead of a string holding it.'],
            ], ['path', 'content']),
        ];
    }

    /**
     * @param array<string, mixed> $args
     */
    public function call(string $name, array $args): string
    {
        $out = match ($name) {
            'list_files' => $this->listFiles((string) ($args['path'] ?? '.'), (bool) ($args['recursive'] ?? false)),
            'read_file' => $this->readFile((string) ($args['path'] ?? ''), (int) ($args['start_line'] ?? 1), (int) ($args['max_lines'] ?? self::MAX_LINES_PER_READ)),
            'search' => $this->search((string) ($args['pattern'] ?? ''), (string) ($args['path'] ?? '.')),
            'git_diff' => $this->gitDiff((string) ($args['range'] ?? ''), isset($args['path']) ? (string) $args['path'] : null),
            'write_file' => $this->writeFile((string) ($args['path'] ?? ''), $args['content'] ?? ''),
            default => 'ERROR: unknown tool: ' . $name,
        };

        return strlen($out) > self::MAX_RESULT_CHARS
            ? substr($out, 0, self::MAX_RESULT_CHARS) . "\n[output cut at " . self::MAX_RESULT_CHARS . " characters; narrow the request]\n"
            : $out;
    }

    private function listFiles(string $path, bool $recursive): string
    {
        $dir = $this->resolve($path);
        if (!is_string($dir) || !is_dir($dir)) {
            return is_array($dir) ? $dir['error'] : 'ERROR: not a directory: ' . $path;
        }

        if (!$recursive) {
            $entries = array_values(array_diff(scandir($dir) ?: [], ['.', '..']));
            sort($entries);
            return implode('', array_map(
                fn(string $entry): string => $this->relative($dir . '/' . $entry) . (is_dir($dir . '/' . $entry) ? '/' : '') . "\n",
                $entries,
            ));
        }

        [$files, $skipped] = $this->walk($dir);
        $out = implode('', array_map(fn(string $file): string => $this->relative($file) . "\n", array_slice($files, 0, self::MAX_LISTED)));
        if (count($files) > self::MAX_LISTED) {
            $out .= sprintf("[%d files in total; list a subdirectory to see the rest]\n", count($files));
        }
        return $out . ($skipped ? "[vendor/ and .git/ are left out; list them by path to see them]\n" : '');
    }

    private function readFile(string $path, int $startLine, int $maxLines): string
    {
        $file = $this->resolve($path);
        if (!is_string($file) || !is_file($file)) {
            return is_array($file) ? $file['error'] : 'ERROR: not a file: ' . $path;
        }

        $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];
        $start = max(1, $startLine);
        $count = max(1, min($maxLines, self::MAX_LINES_PER_READ));
        $end = min(count($lines), $start + $count - 1);

        $out = '';
        for ($n = $start; $n <= $end; $n++) {
            $out .= $n . "\t" . $lines[$n - 1] . "\n";
        }
        if ($end < count($lines)) {
            $out .= sprintf("[lines %d-%d of %d; call read_file again with start_line=%d for more]\n", $start, $end, count($lines), $end + 1);
        }
        return $out;
    }

    private function search(string $pattern, string $path): string
    {
        $regex = '~' . str_replace('~', '\~', $pattern) . '~';
        if ($pattern === '' || @preg_match($regex, '') === false) {
            return 'ERROR: invalid regular expression: ' . $pattern;
        }
        $target = $this->resolve($path);
        if (!is_string($target)) {
            return $target['error'];
        }

        $out = '';
        $matches = 0;
        foreach (is_file($target) ? [$target] : $this->walk($target)[0] as $file) {
            if (filesize($file) > self::MAX_SEARCHED_FILE_BYTES) {
                continue;
            }
            foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $i => $line) {
                if (preg_match($regex, $line) !== 1) {
                    continue;
                }
                if (++$matches > self::MAX_MATCHES) {
                    return $out . '[more than ' . self::MAX_MATCHES . " matches; narrow the pattern or the path]\n";
                }
                $out .= sprintf("%s:%d: %s\n", $this->relative($file), $i + 1, $line);
            }
        }
        return $out === '' ? "[no matches]\n" : $out;
    }

    private function gitDiff(string $range, ?string $path): string
    {
        if (preg_match('/^' . self::REF . '(\.{2,3}' . self::REF . ')?$/', $range) !== 1) {
            return 'ERROR: range must be a ref or <ref>..<ref>';
        }
        $command = ['git', '--no-pager', 'diff', '--no-color', '--no-ext-diff', '--no-textconv', $range];
        if ($path !== null) {
            if ($this->lexicalPath($path) === null) {
                return 'ERROR: path is outside the project: ' . $path;
            }
            array_push($command, '--', $path);
        }

        $result = $this->executor->exec($this->root, $command);
        if ($result->exitCode !== 0) {
            return 'ERROR: git diff failed: ' . trim($result->stderr);
        }
        return $result->stdout === '' ? "[no differences]\n" : $result->stdout;
    }

    /**
     * A model asked for a JSON file often passes the document itself as the
     * argument instead of a string holding it; that is written as JSON and
     * counted, not cast to a string.
     */
    private function writeFile(string $path, mixed $content): string
    {
        if (!in_array($path, $this->writablePaths, true)) {
            return 'ERROR: only these files can be written: ' . implode(', ', $this->writablePaths);
        }
        $target = $this->root . '/' . $path;
        if (is_link($target)) {
            return 'ERROR: refusing to write through a symlink: ' . $path;
        }

        if (is_array($content)) {
            $content = json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
            $this->structuredWrites++;
        }
        $content = is_scalar($content) ? (string) $content : '';
        if (str_ends_with($path, '.json') && !json_validate($content)) {
            json_decode($content);
            $this->rejectedWrites++;
            return sprintf(
                'ERROR: %s was not written: its content is not valid JSON (%s). Inside a string value write a line break as \n and a double quote as \", or pass content as a JSON object instead of a string. Then call write_file again.',
                $path,
                json_last_error_msg(),
            );
        }
        file_put_contents($target, $content);
        $this->wroteOutput = true;
        return sprintf('wrote %s (%d bytes)', $path, strlen($content));
    }

    /**
     * Every file below $dir, sorted, without the dependency and git directories.
     *
     * @return array{0: list<string>, 1: bool} the files, and whether a directory was left out
     */
    private function walk(string $dir): array
    {
        $skipped = false;
        $filter = new \RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            static function (\SplFileInfo $entry) use (&$skipped): bool {
                if ($entry->isLink()) {
                    return false;
                }
                if ($entry->isDir() && in_array($entry->getFilename(), self::SKIPPED_DIRS, true)) {
                    $skipped = true;
                    return false;
                }
                return true;
            },
        );

        $files = [];
        foreach (new RecursiveIteratorIterator($filter) as $entry) {
            $files[] = $entry->getPathname();
        }
        sort($files);
        return [$files, $skipped];
    }

    /**
     * The real path of a project file or directory, or the error to hand the model.
     *
     * @return string|array{error: string}
     */
    private function resolve(string $path): string|array
    {
        $lexical = $this->lexicalPath($path);
        if ($lexical === null) {
            return ['error' => 'ERROR: path is outside the project: ' . $path];
        }
        $real = realpath($lexical);
        if ($real === false) {
            return ['error' => 'ERROR: no such file: ' . $path];
        }
        // realpath follows symlinks, so a link that leaves the project is caught here.
        return $this->isInsideRoot($real) ? $real : ['error' => 'ERROR: path is outside the project: ' . $path];
    }

    /**
     * $path made absolute with "." and ".." folded, or null when that lands outside the root.
     */
    private function lexicalPath(string $path): ?string
    {
        $parts = [];
        foreach (explode('/', str_starts_with($path, '/') ? $path : $this->root . '/' . $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }
        $absolute = '/' . implode('/', $parts);

        return $this->isInsideRoot($absolute) ? $absolute : null;
    }

    private function isInsideRoot(string $absolute): bool
    {
        return $absolute === $this->root || str_starts_with($absolute, $this->root . '/');
    }

    private function relative(string $absolute): string
    {
        return ltrim(substr($absolute, strlen($this->root)), '/');
    }
}
