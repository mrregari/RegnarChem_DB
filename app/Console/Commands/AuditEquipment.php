<?php

namespace App\Console\Commands;

use App\Models\EquipmentItem;
use App\Support\DataFreshness;
use App\Support\EquipmentForkExports;
use App\Support\EquipmentImportReport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class AuditEquipment extends Command
{
    protected $signature = 'equipment:audit {--file= : Проверить отдельный или старый общий JSON вместо каталога выгрузок}';
    protected $description = 'Проверяет выгрузки экипировки и количество записей в БД без изменения данных';

    public function handle(): int
    {
        $expected = array_keys(config('game_sources', []));
        if (!$this->option('file') && EquipmentForkExports::hasExports()) {
            $this->info('Отдельные выгрузки: '.EquipmentForkExports::directory());
            $report = EquipmentForkExports::auditDirectory($expected);
        } else {
            $path = $this->option('file') ?: DataFreshness::dataFile('equipment');
            $data = EquipmentForkExports::read($path);
            if ($data === null) {
                $this->error('JSON отсутствует или повреждён: '.$path);
                $this->line('Сначала выполните php artisan equipment:sync --fork=all --resume.');
                return self::FAILURE;
            }
            // Явно переданный файл одного форка проверяем относительно его источника.
            $singleFork = $this->option('file') && is_array($data['reports'] ?? null) && count($data['reports']) === 1
                ? ($data['reports'][0]['fork'] ?? null) : null;
            if (is_string($singleFork) && in_array($singleFork, $expected, true)) {
                $expected = [$singleFork];
                $report = EquipmentForkExports::inspect($data, $singleFork);
            } else {
                $report = EquipmentImportReport::inspect($data, $expected);
            }
            unset($data);
        }
        $db = Schema::hasTable('equipment_items') ? EquipmentItem::query()->selectRaw('source_fork, COUNT(*) AS total')
            ->groupBy('source_fork')->pluck('total', 'source_fork') : collect();
        $forks = array_values(array_unique(array_merge(array_keys($report['sources']), $db->keys()->all(), $expected)));
        sort($forks);
        $this->table(['Форк', 'В выгрузке', 'В БД', 'БД − выгрузка'], array_map(function ($fork) use ($report, $db) {
            $export = (int) ($report['sources'][$fork] ?? 0);
            $stored = (int) ($db[$fork] ?? 0);
            return [$fork, $export, $stored, $stored - $export];
        }, $forks));
        $this->table(['Категория', 'В выгрузке'], array_map(fn ($key) => [$key, $report['categories'][$key]], array_keys($report['categories'])));
        $this->line('Уникальных корректных записей: '.$report['items'].'; некорректных: '.$report['invalid'].'; дублей: '.$report['duplicates']);
        foreach ($report['issues'] as $issue) $this->warn($issue);
        $this->line('Аудит не меняет БД. Совпадение количества не доказывает тождество всех игровых прототипов.');
        if (!$report['complete']) {
            $this->warn('Покрытие выгрузки неполное или не подтверждено.');
            return self::FAILURE;
        }
        $this->info('Проверенные выгрузки охватывают все запрошенные источники без заявленных ошибок чтения.');
        return self::SUCCESS;
    }
}
