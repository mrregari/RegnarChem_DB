<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

class ExportEquipmentJson extends Command
{
    protected $signature = 'equipment:export-json
        {--file= : Путь итогового JSON (по умолчанию storage/app/exports/equipment.json)}
        {--fork= : Экспортировать только указанный source_fork}';

    protected $description = 'Экспортирует каталог экипировки из БД в JSON для резервного копирования и восстановления';

    public function handle(): int
    {
        $path = $this->option('file') ?: storage_path('app/exports/equipment.json');
        $fork = $this->option('fork');

        try {
            $query = DB::table('equipment_items')->orderBy('id');
            if ($fork !== null && $fork !== '') {
                $query->where('source_fork', $fork);
            }

            $items = [];
            $query->chunkById(500, function ($rows) use (&$items): void {
                foreach ($rows as $row) {
                    $item = (array) $row;
                    foreach (['parent_ids', 'slots', 'tags', 'components'] as $field) {
                        $decoded = json_decode((string) ($item[$field] ?? '[]'), true);
                        $item[$field] = is_array($decoded) ? $decoded : [];
                    }
                    $items[] = $item;
                }
            });

            $payload = [
                'format' => 'regnarchem-equipment-db',
                'schema_version' => 1,
                'exported_at' => now()->toIso8601String(),
                'source' => [
                    'application' => config('app.name'),
                    'database_connection' => DB::connection()->getName(),
                    'fork' => $fork ?: 'all',
                ],
                'count' => count($items),
                'items' => $items,
            ];

            $directory = dirname($path);
            File::ensureDirectoryExists($directory);
            $temporary = $path.'.tmp-'.getmypid();
            File::put($temporary, json_encode(
                $payload,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ).PHP_EOL);
            if (! @rename($temporary, $path)) {
                @unlink($temporary);
                $this->error('Не удалось атомарно сохранить JSON: '.$path);
                return self::FAILURE;
            }

            $this->info('Экспортировано записей экипировки: '.count($items));
            $this->line('Файл: '.$path);
            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Ошибка экспорта: '.$exception->getMessage());
            return self::FAILURE;
        }
    }
}
