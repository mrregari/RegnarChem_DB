<?php

/**
 * Настройка свежего Laravel 10 под проект SS14 Tactical DB.
 * Запуск из корня проекта ПОСЛЕ копирования файлов проекта: php tools/post-install.php [--mysql]
 * Скрипт безопасно запускать повторно (повторно ничего не дублирует).
 */
$root = dirname(__DIR__);
$mysql = in_array('--mysql', $argv ?? [], true);
$log = [];
$say = function (string $m) use (&$log) {
    $log[] = $m;
    echo $m.PHP_EOL;
};

if (PHP_VERSION_ID < 80100) {
    fwrite(STDERR, 'Нужен PHP 8.1 или новее, сейчас '.PHP_VERSION.PHP_EOL);
    exit(1);
}
if (! is_file($root.'/artisan') || ! is_file($root.'/composer.json')) {
    fwrite(STDERR, 'Не найдены artisan/composer.json. Сначала создайте проект: composer create-project laravel/laravel:^10.0 ss14'.PHP_EOL);
    exit(1);
}
$composer = json_decode((string) file_get_contents($root.'/composer.json'), true);
$framework = $composer['require']['laravel/framework'] ?? '';
$major = preg_match('/(\d+)/', $framework, $vm) ? (int) $vm[1] : 10;
if ($major < 10) {
    $say("ВНИМАНИЕ: laravel/framework = '{$framework}'. Проект рассчитан на Laravel 10–13.");
}
$legacy = is_file($root.'/app/Http/Kernel.php'); // Laravel 10: есть Http/Kernel.php, в 11+ его нет
$say($legacy ? 'Обнаружен Laravel 10 (классический Kernel).' : "Обнаружен Laravel {$major} (настройка в bootstrap/app.php).");

// 1. Стандартные миграции Laravel 10 конфликтуют с миграцией пользователей проекта.
if (is_file($root.'/database/migrations/0001_01_01_000000_create_users_table.php')) {
    foreach (['2014_10_12_000000_create_users_table.php', '2014_10_12_100000_create_password_reset_tokens_table.php',
        '2014_10_12_100000_create_password_resets_table.php', '2019_08_19_000000_create_failed_jobs_table.php',
        '2019_12_14_000001_create_personal_access_tokens_table.php'] as $file) {
        $path = $root.'/database/migrations/'.$file;
        if (is_file($path)) {
            unlink($path);
            $say("Удалена стандартная миграция {$file}");
        }
    }
}

// 2. Kernel: алиас role и расписание обновления данных.
$kernelPath = $root.'/app/Http/Kernel.php';
if (is_file($kernelPath)) {
    $kernel = (string) file_get_contents($kernelPath);
    if (strpos($kernel, 'CheckRole') === false) {
        $count = 0;
        $kernel = preg_replace('/(protected \$middlewareAliases = \[\s*\n)/', "$1        'role' => \\App\\Http\\Middleware\\CheckRole::class,\n", $kernel, 1, $count);
        if ($count === 1) {
            file_put_contents($kernelPath, $kernel);
            $say('В app/Http/Kernel.php добавлен алиас middleware «role».');
        } else {
            $say('ОШИБКА: не удалось найти $middlewareAliases в Kernel.php. Добавьте вручную: \'role\' => \\App\\Http\\Middleware\\CheckRole::class,');
        }
    } else {
        $say('Алиас «role» уже есть.');
    }
}
$bootstrap = $root.'/bootstrap/app.php';
if (! $legacy && is_file($bootstrap)) {
    $app = (string) file_get_contents($bootstrap);
    if (strpos($app, 'CheckRole') === false) {
        $count = 0;
        $app = preg_replace('/(->withMiddleware\(function \(Middleware \$middleware\)(?:: void)? \{\s*\n)/', "$1        \$middleware->alias(['role' => \\App\\Http\\Middleware\\CheckRole::class]);\n", $app, 1, $count);
        if ($count === 1) {
            file_put_contents($bootstrap, $app);
            $say('В bootstrap/app.php добавлен алиас middleware «role».');
        } else {
            $say('ОШИБКА: не удалось найти withMiddleware в bootstrap/app.php. Добавьте вручную: $middleware->alias([\'role\' => \\App\\Http\\Middleware\\CheckRole::class]);');
        }
    } else {
        $say('Алиас «role» уже есть в bootstrap/app.php.');
    }
}
$consolePath = $root.'/app/Console/Kernel.php';
if (is_file($consolePath)) {
    $console = (string) file_get_contents($consolePath);
    if (strpos($console, 'data:ensure') === false) {
        $count = 0;
        $console = preg_replace('/(protected function schedule\(Schedule \$schedule\): void\s*\{\s*\n)/', "$1        \$schedule->command('data:ensure --run')->dailyAt('04:17')->withoutOverlapping();\n", $console, 1, $count);
        if ($count === 1) {
            file_put_contents($consolePath, $console);
            $say('В app/Console/Kernel.php добавлено расписание data:ensure.');
        } else {
            $say('Не удалось добавить расписание (необязательно): $schedule->command(\'data:ensure --run\')->dailyAt(\'04:17\');');
        }
    }
}

// 3. .env
if (! is_file($root.'/.env') && is_file($root.'/.env.example')) {
    copy($root.'/.env.example', $root.'/.env');
    $say('Создан .env из .env.example (выполните: php artisan key:generate).');
}
$envPath = $root.'/.env';
if (is_file($envPath)) {
    $env = (string) file_get_contents($envPath);
    $set = function (string $key, string $value) use (&$env) {
        if (preg_match('/^'.preg_quote($key, '/').'=.*$/m', $env)) {
            $env = preg_replace('/^'.preg_quote($key, '/').'=.*$/m', $key.'='.str_replace('\\', '\\\\', $value), $env, 1);
        } else {
            $env = rtrim($env)."\n".$key.'='.$value."\n";
        }
    };
    if (! $mysql) {
        $set('DB_CONNECTION', 'sqlite');
        $env = preg_replace('/^DB_(HOST|PORT|DATABASE|USERNAME|PASSWORD)=.*\R/m', '', $env);
        $sqlite = $root.'/database/database.sqlite';
        if (! is_file($sqlite)) {
            touch($sqlite);
            $say('Создан пустой файл базы database/database.sqlite.');
        }
    }
    $set($legacy ? 'CACHE_DRIVER' : 'CACHE_STORE', 'file');
    $set('SESSION_DRIVER', 'file');
    foreach (['SEED_ADMIN_PASSWORD' => 'Admin-12345', 'SEED_USER_PASSWORD' => 'User-12345', 'DATA_AUTO_UPDATE' => 'true'] as $k => $v) {
        if (! preg_match('/^'.$k.'=/m', $env)) {
            $env = rtrim($env)."\n".$k.'='.$v."\n";
        }
    }
    file_put_contents($envPath, $env);
    $say($mysql ? '.env: проверьте параметры MySQL (DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD).' : '.env настроен на SQLite.');
}

// 4. phpunit.xml: тесты на SQLite в памяти.
$phpunit = $root.'/phpunit.xml';
if (is_file($phpunit)) {
    $x = (string) file_get_contents($phpunit);
    $x2 = preg_replace('/<!--\s*(<env name="DB_(?:CONNECTION|DATABASE)" value="[^"]*"\/>)\s*-->/', '$1', $x);
    if ($x2 !== $x) {
        file_put_contents($phpunit, $x2);
        $say('phpunit.xml: включена тестовая БД SQLite в памяти.');
    }
}

$say('');
$say('Готово. Дальше:');
$say('  php artisan key:generate');
$say('  composer install   (если ещё не выполнено)');
$say('  php artisan migrate --seed');
$say('  php artisan chemistry:sync --file=data.json');
$say('  npm install && npm run build   (или скопируйте готовую папку public/build)');
$say('  php artisan serve');
