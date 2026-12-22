<?php

namespace App\Console\Commands;

use App\Support\EquipmentJsonParser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Преобразует разные JSON-форматы экипировки в единый формат RegnarChem_DB.
 * Команда не подключается к БД и подходит для предварительной проверки файла.
 */
class ParseEquipmentJson extends Command
{
    protected $signature = 'equipment:parse-json
        {--file= : Исходный JSON}
        {--output= : Куда записать нормализованный JSON}
        {--fork= : Форк для записей, у которых источник не указан в самом JSON}
        {--skip-invalid : Пропустить повреждённые или неполные записи}';

    protected $description = 'Распознаёт разные JSON-форматы экипировки и приводит их к схеме проекта';

    public function handle(): int
    {
        $path = (string) $this->option('file');
        if ($path === '') {
            $this->error('Укажи входной файл: --file=storage/app/equipment.json');
            return self::FAILURE;
        }

        try {
            $payload = (new EquipmentJsonParser())->parseFile(
                $path,
                $this->option('fork') ? (string) $this->option('fork') : null
            );

            $report = $payload['parser_report'];
            $this->info('Формат: '.$report['input_format']);
            $this->line('Записей во входном файле: '.$report['input_records']);
            $this->line('Распознано: '.$report['parsed_records']);
            $this->line('Пропущено: '.$report['skipped_records']);

            foreach ($report['warnings'] as $warning) {
                $this->warn($warning);
            }

            foreach ($report['errors'] as $error) {
                $this->error($error);
            }

            if ($report['errors'] !== [] && !$this->option('skip-invalid')) {
                $this->error('Нормализация остановлена. Для пропуска повреждённых строк укажи --skip-invalid.');
                return self::FAILURE;
            }

            if ($payload['count'] === 0) {
                $this->error('Нет корректных предметов для сохранения.');
                return self::FAILURE;
            }

            $output = (string) ($this->option('output') ?: storage_path('app/equipment-normalized.json'));
            $inputReal = realpath($path);
            $outputReal = realpath($output);
            if ($inputReal !== false && $outputReal !== false && $inputReal === $outputReal) {
                throw new RuntimeException('Выходной файл не должен совпадать с исходным.');
            }

            File::ensureDirectoryExists(dirname($output));
            $temporary = $output.'.tmp-'.getmypid();
            $encoded = json_encode(
                $payload,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );

            if (File::put($temporary, $encoded.PHP_EOL) === false || !@rename($temporary, $output)) {
                @unlink($temporary);
                throw new RuntimeException('Не удалось атомарно записать файл: '.$output);
            }

            $this->info('Нормализованный файл сохранён: '.$output);
            $this->line('Его можно передать команде equipment:import-json.');
            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error('Ошибка парсинга: '.$exception->getMessage());
            return self::FAILURE;
        }
    }
}
