<?php

namespace App\Console\Commands;

use App\Support\EquipmentCompactor;
use App\Support\EquipmentJsonParser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ImportEquipmentJson extends Command
{
    protected $signature = 'equipment:import-json
        {--file= : Входной JSON любого поддерживаемого формата}
        {--mode=update : insert, update или replace}
        {--fork= : Форк для записей без source_fork внутри JSON}
        {--skip-invalid : Пропустить повреждённые или неполные записи}';

    protected $description = 'Восстанавливает каталог экипировки из JSON без изменения химических данных';

    private const COLUMNS = [
        'source_fork', 'source_name', 'prototype_id', 'name', 'name_en', 'description', 'lang', 'category',
        'prototype_type', 'parent_ids', 'sprite_path', 'slots', 'tags', 'components',
        'source_file', 'source_url', 'content_hash',
    ];

    public function handle(): int
    {
        $path = $this->option('file');
        $mode = (string) $this->option('mode');
        if (! in_array($mode, ['insert', 'update', 'replace'], true)) {
            $this->error('Режим должен быть insert, update или replace.');
            return self::FAILURE;
        }
        if (! is_string($path) || $path === '' || ! is_file($path) || ! is_readable($path)) {
            $this->error('Укажите доступный JSON через --file=...');
            return self::FAILURE;
        }

        try {
            $payload = (new EquipmentJsonParser())->parseFile(
                $path,
                $this->option('fork') ? (string) $this->option('fork') : null
            );
            $parseReport = $payload['parser_report'];
            $this->line('Распознан формат: '.$parseReport['input_format']);
            foreach ($parseReport['warnings'] as $warning) {
                $this->warn($warning);
            }
            foreach ($parseReport['errors'] as $error) {
                $this->warn($error);
            }
            if ($parseReport['errors'] !== [] && !$this->option('skip-invalid')) {
                throw new \\UnexpectedValueException(
                    'Найдены некорректные записи ('.$parseReport['skipped_records'].'). '.
                    'Исправь JSON или повтори запуск с --skip-invalid.'
                );
            }
            if ($payload['count'] === 0) {
                throw new \\UnexpectedValueException('В JSON нет корректных записей экипировки.');
            }

            $items = [];
            $identities = [];
            foreach ($payload['items'] as $index => $item) {
                if (! is_array($item)
                    || ! is_string($item['source_fork'] ?? null) || trim($item['source_fork']) === ''
                    || ! is_string($item['prototype_id'] ?? null) || trim($item['prototype_id']) === ''
                    || ! is_string($item['name'] ?? null) || trim($item['name']) === '') {
                    throw new \UnexpectedValueException('Некорректная запись экипировки, индекс '.$index.'.');
                }
                $identity = $item['source_fork']."\0".$item['prototype_id'];
                if (isset($identities[$identity])) {
                    throw new \UnexpectedValueException('Повторяется source_fork + prototype_id: '.$item['prototype_id']);
                }
                $identities[$identity] = true;
                foreach (['parent_ids', 'slots', 'tags', 'components'] as $field) {
                    if (isset($item[$field]) && ! is_array($item[$field])) {
                        throw new \UnexpectedValueException("Поле {$field} должно быть массивом (запись {$index}).");
                    }
                }
                $item = EquipmentCompactor::prepare($item);
                $row = [];
                foreach (self::COLUMNS as $column) {
                    $row[$column] = $item[$column] ?? null;
                }
                $row['category'] = $row['category'] ?: 'equipment';
                $row['prototype_type'] = $row['prototype_type'] ?: 'entity';
                foreach (['parent_ids', 'slots', 'tags', 'components'] as $field) {
                    $row[$field] = json_encode($row[$field] ?? [], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                }
                $row['created_at'] = $item['created_at'] ?? now();
                $row['updated_at'] = now();
                $row['_id'] = isset($item['id']) && filter_var($item['id'], FILTER_VALIDATE_INT) !== false
                    ? (int) $item['id'] : null;
                $items[] = $row;
            }

            if ($mode === 'replace' && ! $this->confirm(
                'Режим replace удалит отсутствующие в JSON записи каталога, если на них не ссылаются пользовательские наборы. Продолжить?'
            )) {
                $this->warn('Импорт отменён.');
                return self::SUCCESS;
            }

            $inserted = $updated = $skipped = $deleted = $preserved = 0;
            DB::transaction(function () use ($items, $mode, $identities, &$inserted, &$updated, &$skipped, &$deleted, &$preserved): void {
                foreach (array_chunk($items, 100) as $chunk) {
                    foreach ($chunk as $row) {
                        $id = $row['_id'];
                        unset($row['_id']);
                        $existing = DB::table('equipment_items')
                            ->where('source_fork', $row['source_fork'])
                            ->where('prototype_id', $row['prototype_id'])
                            ->first();

                        if ($existing) {
                            if ($mode === 'insert') {
                                $skipped++;
                                continue;
                            }
                            DB::table('equipment_items')->where('id', $existing->id)->update($row);
                            $updated++;
                            continue;
                        }

                        if ($id !== null && ! DB::table('equipment_items')->where('id', $id)->exists()) {
                            $row['id'] = $id;
                        }
                        DB::table('equipment_items')->insert($row);
                        $inserted++;
                    }
                }

                if ($mode === 'replace') {
                    DB::table('equipment_items')->orderBy('id')->chunkById(500, function ($rows) use ($identities, &$deleted, &$preserved): void {
                        foreach ($rows as $row) {
                            $identity = $row->source_fork."\0".$row->prototype_id;
                            if (isset($identities[$identity])) continue;
                            $referenced = DB::table('loadout_items')->where('equipment_item_id', $row->id)->exists();
                            if ($referenced) {
                                $preserved++;
                                continue;
                            }
                            DB::table('equipment_items')->where('id', $row->id)->delete();
                            $deleted++;
                        }
                    });
                }
            });

            $this->info("Добавлено: {$inserted}; обновлено: {$updated}; пропущено: {$skipped}; удалено: {$deleted}; сохранено из-за ссылок наборов: {$preserved}.");
            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Импорт отменён: '.$exception->getMessage());
            return self::FAILURE;
        }
    }
}
