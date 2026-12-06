<?php

namespace App\Console\Commands;

use App\Support\ReagentAudit;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

final class AuditReagents extends Command
{
    protected $signature = 'chemistry:audit {--file= : Existing extractor JSON} {--output= : New report JSON file}';

    protected $description = 'Audit a saved SS14 chemistry snapshot without changing the catalog or refreshing data';

    public function handle(): int
    {
        $input = (string) ($this->option('file') ?: base_path('data.json'));
        $output = (string) ($this->option('output') ?: storage_path('app/reagent-audit-'.date('Ymd-His').'.json'));
        $created = false;
        $handle = null;
        try {
            if (! is_file($input) || ! is_readable($input)) {
                throw new RuntimeException('Cannot read snapshot: '.$input);
            }
            $contents = file_get_contents($input);
            if ($contents === false) {
                throw new RuntimeException('Cannot read snapshot: '.$input);
            }
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($data)) {
                throw new RuntimeException('Expected an extractor JSON object');
            }
            $report = ReagentAudit::inspect($data);
            $report['snapshot']['sha256'] = hash('sha256', $contents);
            $json = json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n";
            // Exclusive creation protects the source snapshot and previous reports.
            $handle = @fopen($output, 'xb');
            if ($handle === false) {
                throw new RuntimeException('Cannot create report (file exists or parent directory is unavailable): '.$output);
            }
            $created = true;
            $offset = 0;
            while ($offset < strlen($json)) {
                $written = fwrite($handle, substr($json, $offset));
                if ($written === false || $written === 0) {
                    throw new RuntimeException('Cannot write full report: '.$output);
                }
                $offset += $written;
            }
            if (! fclose($handle)) {
                $handle = null;
                throw new RuntimeException('Cannot finish report: '.$output);
            }
            $handle = null;
        } catch (Throwable $exception) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if ($created) {
                @unlink($output);
            }
            $this->error($exception->getMessage());
            return self::FAILURE;
        }

        $summary = $report['summary'];
        $this->table(['Metric', 'Count'], [
            ['Reagents', $summary['reagents']], ['Reactions', $summary['reactions']],
            ['Unknown purpose', $summary['unknown_purpose']],
            ['Duplicate candidate pairs', $summary['duplicate_candidate_pairs']],
            ['Empty with known use', $summary['empty_but_has_known_use']],
            ['Empty without known use', $summary['empty_without_known_use']],
            ['Missing reference IDs', $summary['missing_reference_ids']],
            ['Reaction import issues', $summary['reactions_with_import_issues']],
        ]);
        $this->info('Read-only audit saved: '.$output);
        return self::SUCCESS;
    }
}
