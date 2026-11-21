<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Foundation\Inspiring;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Laravel 11+: расписание задаётся здесь. В Laravel 10 фасада Schedule нет, там расписание в app/Console/Kernel.php
// (его добавляет tools/post-install.php), поэтому блок выполняется только если фасад существует.
if (class_exists(\Illuminate\Support\Facades\Schedule::class)) {
    \Illuminate\Support\Facades\Schedule::command('data:ensure --run')->dailyAt('04:17')->withoutOverlapping();
}
