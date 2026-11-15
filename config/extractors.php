<?php

return [
    // Автоматически обновлять данные в фоне, когда их нет или они устарели.
    'auto_update' => (bool) env('DATA_AUTO_UPDATE', true),

    // Через сколько дней данные считаются устаревшими.
    'max_age_days' => [
        'chemistry' => (int) env('DATA_MAX_AGE_DAYS', 14),
        'equipment' => (int) env('DATA_EQUIPMENT_MAX_AGE_DAYS', 30),
    ],

    // Как часто (минуты) проверять актуальность при просмотре страниц.
    'check_every_minutes' => 10,

    // Через сколько минут повторять попытку после неудачи (нет Python, нет интернета и т.п.).
    'retry_after_minutes' => 360,

    // Сколько часов обновление считается «идущим», если оно не сообщило о завершении.
    'running_timeout_hours' => 3,

    // Команды запуска. Пусто = определить автоматически (python на Windows, python3 на Linux/macOS).
    'python' => env('SS14_PYTHON'),
    'php' => env('PHP_CLI_BINARY'),
];
