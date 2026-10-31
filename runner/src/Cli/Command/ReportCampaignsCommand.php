<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Cli\Command;

use DateTimeImmutable;
use DateTimeZone;
use LlmDispatch\Runner\Analysis\CampaignReport;
use LlmDispatch\Runner\Cli\CommandInterface;
use LlmDispatch\Runner\Report\CampaignReportWriter;
use RuntimeException;

/**
 * report-campaigns [--campaign=<name>[,<name>]] [--out-dir=docs/generated] [--include-probes]
 *
 * One markdown fragment per campaign in results/campaigns.json, generated from
 * the result rows the manifest names (plus any re-judge files it lists), so the
 * public docs can include them instead of hand-aggregated tables. Variable N
 * and rerouted cells are reported, not rejected. Probe campaigns are skipped
 * unless asked for.
 */
final class ReportCampaignsCommand implements CommandInterface
{
    public function __construct(
        private readonly CampaignReport $report,
        private readonly CampaignReportWriter $writer,
        private readonly string $repoRoot,
        private readonly string $defaultOutDir,
    ) {}

    public function run(array $args): int
    {
        $outDir = $this->argValue($args, '--out-dir=') ?? $this->defaultOutDir;
        if (!str_starts_with($outDir, '/')) {
            $outDir = $this->repoRoot . '/' . $outDir;
        }
        $only = $this->argValue($args, '--campaign=');
        $onlyList = $only === null ? null : array_values(array_filter(explode(',', $only)));
        $includeProbes = in_array('--include-probes', $args, true);

        try {
            $campaigns = $this->report->campaigns();
        } catch (RuntimeException $e) {
            fwrite(STDERR, "Error: {$e->getMessage()}\n");
            return 2;
        }

        if (!is_dir($outDir)) {
            mkdir($outDir, 0777, true);
        }
        $generatedAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');

        $written = [];
        foreach ($campaigns as $name => $campaign) {
            if ($onlyList !== null && !in_array($name, $onlyList, true)) {
                continue;
            }
            if (!$includeProbes && ($campaign['kind'] ?? 'capacity') === 'probe') {
                continue;
            }
            if (!isset($campaign['results'])) {
                continue;
            }
            try {
                $rows = $this->report->rows($campaign);
            } catch (RuntimeException $e) {
                fwrite(STDERR, "{$name}: {$e->getMessage()}\n");
                continue;
            }
            if ($rows === []) {
                fwrite(STDERR, "{$name}: no rows\n");
                continue;
            }
            $md = $this->writer->render($name, $campaign, $this->report->cells($rows), $generatedAt);
            $path = $outDir . '/' . $name . '.md';
            if (is_file($path) && self::withoutStamp((string) file_get_contents($path)) === self::withoutStamp($md)) {
                $unchanged[] = $name;
                continue;
            }
            file_put_contents($path, $md);
            $written[$name] = ['path' => $path, 'rows' => count($rows)];
        }

        echo json_encode(['written' => $written, 'unchanged' => $unchanged ?? []], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";

        return $written === [] && ($unchanged ?? []) === [] ? 1 : 0;
    }

    /**
     * A fragment whose only difference is the `generated:` timestamp is left
     * alone, so regenerating keeps unrelated fragments out of the diff.
     */
    private static function withoutStamp(string $md): string
    {
        return (string) preg_replace('/ · generated: \S+/', '', $md);
    }

    /**
     * @param list<string> $args
     */
    private function argValue(array $args, string $prefix): ?string
    {
        foreach ($args as $arg) {
            if (str_starts_with($arg, $prefix)) {
                return substr($arg, strlen($prefix));
            }
        }
        return null;
    }
}
