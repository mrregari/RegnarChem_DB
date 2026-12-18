<?php

namespace App\Console\Commands;

use App\Support\DataFreshness;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class EnsureData extends Command
{
    protected $signature = 'data:ensure {--run : Выполнить обновление (без флага только показывает состояние)} {--force : Обновить, даже если данные свежие}';

    protected $description = 'Проверяет данные игры и сама запускает Python-экстракторы, если данных нет или они устарели';

    public function handle(): int
    {
        if (! $this->option('run')) {
            foreach (DataFreshness::DATASETS as $ds) {
                $st = DataFreshness::status($ds);
                $this->line(sprintf('%-10s %-8s строк: %d, возраст: %s дн.%s%s', $ds, $st['state'], $st['rows'],
                    $st['age_days'] ?? '—', $st['running'] ? ', идёт обновление' : '', $st['error'] ? ', ошибка: '.$st['error'] : ''));
            }
            $this->comment('Для обновления: php artisan data:ensure --run');

            return self::SUCCESS;
        }

        $dir = storage_path('app/extractors');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $lock = fopen($dir.'/run.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->warn('Обновление уже выполняется в другом процессе.');

            return self::SUCCESS;
        }

        $exit = self::SUCCESS;
        foreach (DataFreshness::DATASETS as $ds) {
            $st = DataFreshness::status($ds);
            if (! $this->option('force') && $st['state'] === 'fresh') {
                DataFreshness::clearStarted($ds);
                continue;
            }
            $this->info("[{$ds}] состояние: {$st['state']}");
            if (! $this->update($ds, $st['state'])) {
                $exit = self::FAILURE;
            }
        }
        flock($lock, LOCK_UN);
        fclose($lock);

        return $exit;
    }

    /** Сначала быстрый импорт готового файла (только PHP), затем при необходимости запуск Python. */
    private function update(string $dataset, string $state): bool
    {
        $command = $dataset === 'equipment' ? 'equipment:sync' : 'chemistry:sync';
        $file = DataFreshness::dataFile($dataset);

        // Для экипировки используем отдельные JSON; большой старый файл не читаем автоматически.
        if ($dataset !== 'equipment' && $state === 'missing' && is_file($file)) {
            $this->line('Импорт готового файла '.basename($file).' (без Python)…');
            if (Artisan::call($command, ['--file' => $file], $this->output) === self::SUCCESS
                && DataFreshness::status($dataset)['state'] === 'fresh') {
                return true;
            }
        }

        $this->line('Запуск экстрактора Python…');
        $options = $dataset === 'equipment' && !$this->option('force') ? ['--resume' => true] : [];
        if (Artisan::call($command, $options, $this->output) === self::SUCCESS) {
            return true;
        }
        $had = DataFreshness::status($dataset)['rows'] > 0;
        // Последовательный импорт уже записывает список неудачных форков.
        if ($dataset !== 'equipment' || !DataFreshness::status($dataset)['failed_recently']) {
            DataFreshness::markFailure($dataset, 'Экстрактор не отработал (нет Python/интернета или ошибка сканирования).'.($had ? ' Остаются прежние данные.' : ''));
        }
        $this->error("[{$dataset}] не удалось обновить. Повтор через ".config('extractors.retry_after_minutes').' мин.');

        return false;
    }
}
