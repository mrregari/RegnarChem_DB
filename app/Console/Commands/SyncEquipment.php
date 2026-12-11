<?php

namespace App\Console\Commands;

use App\Support\DataFreshness;
use App\Support\EquipmentCompactor;
use App\Support\EquipmentDeduplicator;
use App\Support\EquipmentForkExports;
use App\Support\EquipmentImportReport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Throwable;

class SyncEquipment extends Command
{
    protected $signature = 'equipment:sync
        {--file= : Импорт готового JSON вместо сканирования}
        {--fork=all : ID форка из config/game_sources.php или all}
        {--workers=2 : Число одновременных загрузок YAML в одном форке (1–8)}
        {--resume : Использовать свежие проверенные выгрузки и загрузить недостающие форки}
        {--max-files-per-fork=0 : Ограничение для диагностики одного форка}
        {--allow-partial : Разрешить неполный импорт без отметки свежести}';

    protected $description = 'Последовательно извлекает и импортирует экипировку игровых форков SS14';

    public function handle(): int
    {
        $fork = (string) $this->option('fork');
        $registry = config('game_sources', []);
        $workers = filter_var($this->option('workers'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 8]]);
        $limit = filter_var($this->option('max-files-per-fork'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($workers === false || $limit === false) {
            $this->error('Укажите --workers от 1 до 8 и неотрицательный --max-files-per-fork.');
            return self::FAILURE;
        }
        if ($fork !== 'all' && (!isset($registry[$fork]) || !preg_match('/\A[a-zA-Z0-9_-]+\z/', $fork))) {
            $this->error('Неизвестный игровой форк: '.$fork);
            return self::FAILURE;
        }
        $path = $this->option('file');
        $partialRequested = $this->option('allow-partial') || $limit > 0;
        if ($fork === 'all' && !$path && $partialRequested) {
            $this->error('Диагностические ограничения применяйте к одному форку: --fork=vanilla.');
            return self::FAILURE;
        }
        $dir = EquipmentForkExports::directory();
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            $this->error('Не удалось создать каталог выгрузок: '.$dir);
            return self::FAILURE;
        }
        // Полный обход защищён отдельной блокировкой; каждый дочерний импорт — своей.
        $lockName = $fork === 'all' ? '.batch.lock' : '.fork-'.$fork.'.lock';
        $lock = fopen($dir.'/'.$lockName, 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) fclose($lock);
            $this->error('Импорт уже выполняется: '.$fork);
            return self::FAILURE;
        }
        try {
            if ($fork === 'all' && !$path) return $this->syncAll($registry, $workers);
            return $this->syncOne($fork, $registry, $workers, $limit, $partialRequested);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Отдельный PHP-процесс на форк: после его завершения ОС освобождает память. */
    private function syncAll(array $registry, int $workers): int
    {
        if ($registry === []) {
            $this->error('Реестр игровых источников пуст.');
            return self::FAILURE;
        }
        $failed = [];
        $timestamps = [];
        $index = 0;
        foreach (array_keys($registry) as $fork) {
            DataFreshness::markStarted('equipment');
            $this->info(sprintf('[%d/%d] %s', ++$index, count($registry), $fork));
            $args = [PHP_BINARY, '-d', 'memory_limit='.ini_get('memory_limit'), base_path('artisan'), 'equipment:sync', '--fork='.$fork, '--workers='.$workers];
            if ($this->option('resume')) $args[] = '--resume';
            if (!$this->runProcess($args, 8100, ['PYTHONUNBUFFERED' => '1'])) {
                $failed[] = $fork;
                $this->warn('Форк не завершён: '.$fork.'. Продолжаем со следующим.');
                continue;
            }
            $snapshot = EquipmentForkExports::path($fork);
            clearstatcache(true, $snapshot);
            if (!is_file($snapshot) || !($at = filemtime($snapshot))) {
                $failed[] = $fork;
                continue;
            }
            $timestamps[] = $at;
        }
        if ($failed !== []) {
            $message = 'Не завершены форки: '.implode(', ', $failed).'. Успешные импорты сохранены.';
            DataFreshness::markFailure('equipment', $message);
            $this->error($message);
            $this->line('Продолжение: php artisan equipment:sync --fork=all --resume --workers='.$workers);
            return self::FAILURE;
        }
        // Возраст общего набора определяет самая старая из использованных выгрузок.
        DataFreshness::markSuccess('equipment', min($timestamps));
        $this->info('Все '.count($registry).' форков успешно импортированы. Выгрузки: '.EquipmentForkExports::directory());
        return self::SUCCESS;
    }

    private function runProcess(array $args, int $timeout, array $env = []): bool
    {
        $process = new Process($args, base_path(), $env);
        $process->setTimeout($timeout);
        try {
            $process->run(function (string $type, string $buffer) use ($process): void {
                $this->output->write($buffer);
                // Вывод уже передан в консоль: не копим его в родительском процессе.
                if ($type === Process::ERR) $process->clearErrorOutput();
                else $process->clearOutput();
            });
            return $process->isSuccessful();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());
            return false;
        }
    }

    private function syncOne(string $fork, array $registry, int $workers, int $limit, bool $partialRequested): int
    {
        $path = $this->option('file');
        $scanned = false;
        $data = null;
        $snapshot = $fork !== 'all' ? EquipmentForkExports::path($fork) : null;
        if (!$path && $snapshot && $this->option('resume') && !$partialRequested && is_file($snapshot)) {
            $candidate = EquipmentForkExports::read($snapshot);
            if ($candidate !== null && EquipmentForkExports::canResume($candidate, $fork, $registry[$fork], (int) filemtime($snapshot), (int) config('extractors.max_age_days.equipment', 30))) {
                $path = $snapshot;
                $data = $candidate;
                $this->info('Используем сохранённую выгрузку: '.$fork);
            }
            unset($candidate);
        }
        if (!$path) {
            $scanned = true;
            $path = EquipmentForkExports::directory().'/.scan-'.$fork.'-'.getmypid().'.json';
            $args = [DataFreshness::python(), '-u', DataFreshness::script('ss14_equipment_extractor.py'), '--output', $path, '--fork', $fork, '--workers', (string) $workers];
            if ($limit > 0) array_push($args, '--max-files-per-fork', (string) $limit);
            if (!$this->runProcess($args, 7200, array_merge(DataFreshness::pythonEnv(), ['SS14_PHP' => PHP_BINARY]))) {
                $this->error('Сканирование не завершилось. Прежние строки форка не изменены.');
                if (is_file($path)) $this->line('Диагностический JSON: '.$path);
                return self::FAILURE;
            }
        }
        $data ??= EquipmentForkExports::read($path);
        if ($data === null || !is_array($data['items'] ?? null)) {
            $this->error('Некорректный или отсутствующий JSON: '.$path);
            return self::FAILURE;
        }
        if ($snapshot && !EquipmentForkExports::belongsTo($data, $fork)) {
            $this->error('JSON не соответствует выбранному форку: '.$path);
            return self::FAILURE;
        }
        $audit = $snapshot ? EquipmentForkExports::inspect($data, $fork) : EquipmentImportReport::inspect($data, array_keys($registry));
        foreach ($audit['issues'] as $issue) $this->warn($issue);
        if ($audit['invalid'] || $audit['duplicates'] || (!$audit['complete'] && !$partialRequested)) {
            $this->error('Выгрузка повреждена или неполна. Прежние строки не изменены. Файл: '.$path);
            return self::FAILURE;
        }

        $count = $skipped = $removed = 0;
        $dedupFork = $snapshot ? $fork : null;
        $ancestors = $dedupFork ? EquipmentDeduplicator::ancestors($dedupFork, $registry) : [];
        try {
            DB::transaction(function () use ($data, $ancestors, $dedupFork, &$count, &$skipped, &$removed): void {
                // Пакеты по 50 строк ограничивают память PHP и размер SQL-запроса.
                $length = count($data['items']);
                for ($offset = 0; $offset < $length; $offset += 50) {
                    $rows = [];
                    $duplicates = [];
                    $batch = array_map(fn ($item) => EquipmentCompactor::prepare($item), array_slice($data['items'], $offset, 50));
                    $inherited = EquipmentDeduplicator::inherited($ancestors, array_column($batch, 'prototype_id'));
                    foreach ($batch as $item) {
                        // Предмет, не отличающийся от записи родительского форка, второй раз не храним.
                        $parent = $inherited[$item['prototype_id']] ?? null;
                        if (EquipmentDeduplicator::isDuplicate($item['content_hash'], $parent)) {
                            $duplicates[$item['prototype_id']] = $parent['id'];
                            $skipped++;
                            continue;
                        }
                        $rows[] = [
                            'source_fork' => $item['source_fork'],
                            'source_name' => $item['source_name'] ?? null,
                            'prototype_id' => $item['prototype_id'],
                            'name' => $item['name'],
                            'name_en' => isset($item['name_en']) ? mb_substr((string) $item['name_en'], 0, 255) : null,
                            'description' => $this->normalizeDescription($item['description'] ?? null),
                            'lang' => isset($item['lang']) ? mb_substr((string) $item['lang'], 0, 8) : null,
                            'category' => $item['category'] ?? 'equipment',
                            'prototype_type' => mb_substr((string) ($item['prototype_type'] ?? 'entity'), 0, 50),
                            'parent_ids' => json_encode($item['parent_ids'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                            'sprite_path' => $item['sprite_path'] ?? null,
                            'slots' => json_encode($item['slots'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                            'tags' => json_encode($item['tags'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                            'components' => json_encode($item['components'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                            'source_file' => $item['source_file'] ?? null,
                            'source_url' => $item['source_url'] ?? null,
                            'content_hash' => $item['content_hash'],
                            'created_at' => now(), 'updated_at' => now(),
                        ];
                    }
                    if ($duplicates && $dedupFork) {
                        // Копия, сохранённая прошлым импортом, больше не нужна.
                        $removed += EquipmentDeduplicator::dropOwn($dedupFork, $duplicates);
                    }
                    if ($rows) {
                        DB::table('equipment_items')->upsert(
                            $rows,
                            ['source_fork', 'prototype_id'],
                            ['source_name', 'name', 'name_en', 'description', 'lang', 'category', 'prototype_type', 'parent_ids', 'sprite_path', 'slots', 'tags', 'components', 'source_file', 'source_url', 'content_hash', 'updated_at']
                        );
                        $count += count($rows);
                    }
                }
            });
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Импорт экипировки не завершился: '.$exception->getMessage());
            return self::FAILURE;
        }

        $reports = $data['reports'] ?? [];
        $this->info("Импортировано/обновлено прототипов экипировки: {$count}; пропущено дублей родительских форков: {$skipped}; удалено старых копий: {$removed}.");
        foreach ($reports as $report) {
            if (is_array($report)) {
                if (! empty($report['error'])) {
                    $this->warn(sprintf('%s: источник пропущен — %s', $report['name'] ?? $report['fork'] ?? '?', $report['error']));
                } else {
                    $this->line(sprintf('%s: %s предметов, %s файлов, ошибок чтения: %s', $report['name'] ?? $report['fork'] ?? '?', $report['items'] ?? 0, $report['files'] ?? 0, $report['failed_files'] ?? 0));
                }
            }
        }
        unset($data, $reports);
        if (!$audit['complete'] || $partialRequested) {
            $this->warn('Частичный импорт: проверенная выгрузка и общая отметка свежести не изменены.');
            if ($scanned) $this->line('Диагностический JSON: '.$path);
            return self::SUCCESS;
        }
        if ($snapshot) {
            // Сохраняем полную выгрузку только после успешной транзакции этого форка.
            if ($scanned) {
                $saved = rename($path, $snapshot);
            } elseif (realpath($path) === realpath($snapshot)) {
                $saved = true;
            } else {
                $temporary = $snapshot.'.tmp-'.getmypid();
                $saved = copy($path, $temporary) && touch($temporary, (int) filemtime($path)) && rename($temporary, $snapshot);
                if (is_file($temporary)) unlink($temporary);
            }
            if (!$saved) {
                $this->error('Строки импортированы, но файл форка не сохранён: '.$path);
                return self::FAILURE;
            }
            $this->info('Выгрузка сохранена: '.$snapshot);
            return self::SUCCESS;
        }
        // Поддержка ранее созданного общего JSON, импортированного явно через --file.
        DataFreshness::markSuccess('equipment', (int) filemtime($path));
        return self::SUCCESS;
    }

    private function normalizeDescription(mixed $description): ?string
    {
        if (! is_string($description)) return null;
        $description = trim(preg_replace('/\\s+/u', ' ', $description) ?? $description);
        // Прототипы SS14 часто содержат ключ локализации Fluent, например $item-description.
        // Не показываем такой ключ как описание до разрешения локализации экстрактором.
        if ($description === '' || preg_match('/^\$[a-zA-Z0-9_.-]+$/', $description)) return null;
        return mb_substr($description, 0, 5000);
    }

}
