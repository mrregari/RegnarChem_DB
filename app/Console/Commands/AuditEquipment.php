<?php

namespace App\Console\Commands;

use App\Models\EquipmentItem;
use App\Support\DataFreshness;
use App\Support\EquipmentImportReport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class AuditEquipment extends Command
{
    protected $signature = 'equipment:audit {--file= : Existing equipment export to inspect}';
    protected $description = 'Check equipment export coverage and imported counts without changing data';

    public function handle(): int
    {
        $path = $this->option('file') ?: DataFreshness::dataFile('equipment');
        if (!is_file($path) || !is_readable($path)) {
            $this->error('Equipment JSON is missing or unreadable: '.$path);
            return self::FAILURE;
        }
        if (ini_get('memory_limit') !== '-1') ini_set('memory_limit', '1024M');
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            $this->error('Invalid JSON: '.json_last_error_msg());
            return self::FAILURE;
        }
        $report = EquipmentImportReport::inspect($data, array_keys(config('game_sources', [])));
        $db = Schema::hasTable('equipment_items') ? EquipmentItem::query()->selectRaw('source_fork, COUNT(*) AS total')
            ->groupBy('source_fork')->pluck('total', 'source_fork') : collect();
        $forks = array_values(array_unique(array_merge(array_keys($report['sources']), $db->keys()->all(), array_keys(config('game_sources', [])))));
        sort($forks);
        $this->table(['Source', 'Export identities', 'DB rows', 'DB - export'], array_map(function ($fork) use ($report, $db) {
            $export = (int) ($report['sources'][$fork] ?? 0);
            $stored = (int) ($db[$fork] ?? 0);
            return [$fork, $export, $stored, $stored - $export];
        }, $forks));
        $this->table(['Category', 'Export count'], array_map(fn ($key) => [$key, $report['categories'][$key]], array_keys($report['categories'])));
        $this->line('Unique valid items: '.$report['items'].'; invalid: '.$report['invalid'].'; repeated identities: '.$report['duplicates']);
        foreach ($report['issues'] as $issue) $this->warn($issue);
        $this->line('Read-only audit. Matching counts do not prove that all upstream prototypes are present or identical.');
        if (!$report['complete']) {
            $this->warn('Export coverage is incomplete or unverified.');
            return self::FAILURE;
        }
        $this->info('Export reports cover every configured source without a reported read error.');
        return self::SUCCESS;
    }
}
