<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

trait CreatesApplication
{
    /**
     * Создаёт приложение для безопасного тестирования.
     */
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        // Проверяем фактическую конфигурацию после загрузки, включая возможный кэш.
        $config = $app->make('config');
        if (!$app->environment('testing') || $config->get('database.default') !== 'sqlite'
            || $config->get('database.connections.sqlite.database') !== ':memory:'
            || $config->get('database.connections.sqlite.url')) {
            throw new \RuntimeException('Тесты остановлены: нужна отдельная SQLite :memory:. Выполните php artisan optimize:clear.');
        }
        $config->set('extractors.auto_update', false);

        return $app;
    }
}
