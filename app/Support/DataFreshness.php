<?php

namespace App\Support;

use App\Models\Reagent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Следит за тем, есть ли в базе данные игры и не устарели ли они, и запускает
 * Python-экстракторы в фоне, если данных нет (A) или они старые (B).
 */
final class DataFreshness
{
    public const DATASETS = ['chemistry', 'equipment'];

    /** Чистая функция состояния: missing | stale | fresh. */
    public static function evaluate(int $rowCount, ?int $syncedAt, int $maxAgeDays, ?int $now = null): string
    {
        if ($rowCount <= 0) {
            return 'missing';
        }
        if ($syncedAt === null) {
            return 'fresh'; // возраст неизвестен: не дёргаем сеть, часы запускаются в kick()
        }

        return (($now ?? time()) - $syncedAt) > $maxAgeDays * 86400 ? 'stale' : 'fresh';
    }

    public static function dataFile(string $dataset): string
    {
        return $dataset === 'equipment' ? storage_path('app/equipment-items.json') : base_path('data.json');
    }

    /** Скрипт лежит в tools/extractors (вместе с config.py); иначе используется старое место в корне проекта. */
    public static function script(string $name): string
    {
        $hidden = base_path('tools/extractors/' . $name);

        return is_file($hidden) ? $hidden : base_path($name);
    }

    public static function python(): string
    {
        $configured = config('extractors.python');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }
        $venv = PHP_OS_FAMILY === 'Windows' ? base_path('.venv\\Scripts\\python.exe') : base_path('.venv/bin/python');
        if (is_file($venv)) {
            return $venv;
        }

        return PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3';
    }

    /** Переменная окружения для скриптов: где лежит проект (сюда пишутся data.json, cache, sprites). */
    public static function pythonEnv(): array
    {
        return array_filter([
            'SS14_PROJECT_ROOT' => base_path(),
            'PYTHONIOENCODING' => 'utf-8',
            'GH_TOKEN' => env('GH_TOKEN'),
        ]);
    }

    public static function rowCount(string $dataset): int
    {
        try {
            $table = $dataset === 'equipment' ? 'equipment_items' : 'reagents';
            if (! Schema::hasTable($table)) {
                return 0;
            }

            return $dataset === 'equipment' ? (int) DB::table($table)->count() : Reagent::query()->count();
        } catch (Throwable) {
            return 0;
        }
    }

    // ───────── файл состояния ─────────

    private static function statePath(): string
    {
        return storage_path('app/extractors/state.json');
    }

    public static function readState(): array
    {
        $raw = is_file(self::statePath()) ? @file_get_contents(self::statePath()) : false;
        $data = $raw ? json_decode($raw, true) : null;

        return is_array($data) ? $data : [];
    }

    private static function update(string $dataset, callable $change): void
    {
        $dir = dirname(self::statePath());
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $fp = @fopen(self::statePath(), 'c+');
        if (! $fp) {
            return;
        }
        flock($fp, LOCK_EX);
        $state = json_decode((string) stream_get_contents($fp), true);
        $state = is_array($state) ? $state : [];
        $state[$dataset] = $change(is_array($state[$dataset] ?? null) ? $state[$dataset] : []);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        flock($fp, LOCK_UN);
        fclose($fp);
    }

    public static function markSuccess(string $dataset, ?int $at = null): void
    {
        self::update($dataset, fn ($s) => ['synced_at' => $at ?? time(), 'started_at' => null, 'failed_at' => null, 'error' => null]);
    }

    public static function markFailure(string $dataset, string $message): void
    {
        self::update($dataset, fn ($s) => array_merge($s, ['started_at' => null, 'failed_at' => time(), 'error' => mb_substr($message, 0, 300)]));
    }

    public static function markStarted(string $dataset): void
    {
        self::update($dataset, fn ($s) => array_merge($s, ['started_at' => time()]));
    }

    public static function clearStarted(string $dataset): void
    {
        self::update($dataset, fn ($s) => array_merge($s, ['started_at' => null]));
    }

    // ───────── статус ─────────

    /** @return array{state:string,rows:int,synced_at:?int,age_days:?float,running:bool,failed_recently:bool,error:?string} */
    public static function status(string $dataset): array
    {
        $s = self::readState()[$dataset] ?? [];
        $rows = self::rowCount($dataset);
        $file = self::dataFile($dataset);
        $syncedAt = isset($s['synced_at']) ? (int) $s['synced_at'] : null;
        if ($syncedAt === null && $rows > 0 && is_file($file)
            && ($dataset !== 'equipment' || !EquipmentForkExports::hasExports())) {
            $syncedAt = (int) filemtime($file); // данные импортированы до появления этого механизма
        }
        $maxAge = (int) config('extractors.max_age_days.'.$dataset, 14);
        $running = isset($s['started_at']) && (time() - (int) $s['started_at']) < (int) config('extractors.running_timeout_hours', 3) * 3600;
        $failedRecently = isset($s['failed_at']) && (time() - (int) $s['failed_at']) < (int) config('extractors.retry_after_minutes', 360) * 60;

        // Несколько загруженных форков ещё не подтверждают свежесть всего каталога.
        $state = $dataset === 'equipment' && $rows > 0 && $syncedAt === null
            ? 'stale' : self::evaluate($rows, $syncedAt, $maxAge);

        return [
            'state' => $state,
            'rows' => $rows,
            'synced_at' => $syncedAt,
            'age_days' => $syncedAt ? round((time() - $syncedAt) / 86400, 1) : null,
            'running' => $running,
            'failed_recently' => $failedRecently,
            'error' => $s['error'] ?? null,
        ];
    }

    public static function needsRun(array $status): bool
    {
        return $status['state'] !== 'fresh' && ! $status['running'] && ! $status['failed_recently'];
    }

    // ───────── автозапуск ─────────

    /**
     * Дёшево проверяет данные (не чаще раза в N минут) и при необходимости запускает обновление в фоне.
     * Возвращает текст уведомления для шапки сайта или null.
     */
    public static function kick(): ?string
    {
        // В консоли и в тестах фоновые процессы не запускаем.
        if (! config('extractors.auto_update') || app()->runningInConsole() || app()->runningUnitTests()) {
            return null;
        }
        try {
            $notice = null;
            $toRun = [];
            $check = Cache::add('data-freshness-check', 1, now()->addMinutes((int) config('extractors.check_every_minutes', 10)));
            foreach (self::DATASETS as $ds) {
                $st = self::status($ds);
                if ($check && self::needsRun($st)) {
                    $toRun[] = $ds;
                }
                if ($st['running'] && $st['state'] === 'missing') {
                    $notice = 'Каталог пуст: данные загружаются в фоне. Обновите страницу через несколько минут.';
                } elseif ($st['state'] === 'missing' && $st['failed_recently'] && $ds === 'chemistry') {
                    $notice = 'Данные игры не загружены (автозагрузка не удалась). Запустите вручную: php artisan data:ensure --run. Подробности в storage/logs/data-ensure.log.';
                }
            }
            if ($toRun && self::spawn()) {
                foreach ($toRun as $ds) {
                    self::markStarted($ds);
                }
                if (in_array('chemistry', $toRun, true) && self::status('chemistry')['state'] === 'missing') {
                    $notice = 'Каталог пуст: запущена фоновая загрузка данных. Обновите страницу через несколько минут.';
                }
            }

            return $notice;
        } catch (Throwable $e) {
            Log::warning('DataFreshness::kick: '.$e->getMessage());

            return null;
        }
    }

    private static function phpBinary(): string
    {
        $configured = config('extractors.php');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }
        $base = strtolower(basename(PHP_BINARY));

        return (PHP_BINARY === '' || preg_match('/fpm|cgi|apache|httpd|lsphp/', $base)) ? 'php' : PHP_BINARY;
    }

    /** Запускает `php artisan data:ensure --run` отдельным процессом, не дожидаясь завершения. */
    public static function spawn(): bool
    {
        $log = storage_path('logs/data-ensure.log');
        $php = escapeshellarg(self::phpBinary());
        $artisan = escapeshellarg(base_path('artisan'));
        $out = escapeshellarg($log);
        if (PHP_OS_FAMILY === 'Windows') {
            if (! function_exists('popen')) {
                return false;
            }
            $handle = @popen('start /B "" '.$php.' '.$artisan.' data:ensure --run >> '.$out.' 2>&1', 'r');

            if (! is_resource($handle)) {
                return false;
            }
            pclose($handle);

            return true;
        }
        if (! function_exists('exec')) {
            return false;
        }
        @exec('nohup '.$php.' '.$artisan.' data:ensure --run >> '.$out.' 2>&1 &');

        return true;
    }
}
