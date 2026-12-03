<?php

return [
    // Пароли демонстрационных учётных записей (php artisan db:seed). Смените их на рабочем сервере.
    'admin_password' => env('SEED_ADMIN_PASSWORD', 'Admin-12345'),
    'user_password' => env('SEED_USER_PASSWORD', 'User-12345'),
];
