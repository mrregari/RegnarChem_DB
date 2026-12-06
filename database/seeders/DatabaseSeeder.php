<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\EquipmentLoadout;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Создаёт учётные записи для первого запуска и демонстрации.
     * Пароли задаются в .env (SEED_ADMIN_PASSWORD, SEED_USER_PASSWORD, см. config/demo.php); смените их после установки.
     * Игровые данные (реагенты, реакции, экипировка) загружаются отдельно: php artisan data:ensure --run.
     */
    public function run(): void
    {
        $adminPassword = (string) config('demo.admin_password');
        $userPassword = (string) config('demo.user_password');
        // Демонстрационные учётные записи не создаются с известными паролями на рабочем сервере.
        if (app()->environment('production') && (strlen($adminPassword) < 12 || strlen($userPassword) < 12
            || in_array($adminPassword, ['Admin-12345', 'User-12345'], true)
            || in_array($userPassword, ['Admin-12345', 'User-12345'], true))) {
            throw new \RuntimeException('Для рабочей среды задайте уникальные SEED_ADMIN_PASSWORD и SEED_USER_PASSWORD или не запускайте демо-сидер.');
        }

        // Повторный запуск не сбрасывает пароль и роль существующего пользователя.
        User::firstOrCreate(['email' => 'admin@ss14.local'], [
            'name' => 'Администратор',
            'password' => Hash::make($adminPassword),
            'role' => 'admin',
        ]);
        $demo = User::firstOrCreate(['email' => 'user@ss14.local'], [
            'name' => 'Демо-пользователь',
            'password' => Hash::make($userPassword),
            'role' => 'user',
        ]);

        // Набор «на модерации», чтобы на защите было что одобрять.
        $category = Category::firstOrCreate(['name' => 'Демо', 'type' => 'equipment'], ['description' => 'Категория для демонстрации']);
        EquipmentLoadout::firstOrCreate(['name' => 'Демо: тестовый набор', 'user_id' => $demo->id], [
            'description' => 'Запись для демонстрации модерации.',
            'role' => 'Демонстрация',
            'category_id' => $category->id,
            'status' => 'draft',
        ]);

        $this->command?->info('Администратор: admin@ss14.local, пользователь: user@ss14.local (пароли в .env или значения по умолчанию из config/demo.php).');
    }
}
