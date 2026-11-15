<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Foundation\Inspiring;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Еженедельное обновление каталога (chemistry:sync) в Laravel 10 задаётся в app/Console/Kernel.php, метод schedule().
