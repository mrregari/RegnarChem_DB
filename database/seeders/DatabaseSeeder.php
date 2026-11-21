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
        $adminPassword = env('SEED_ADMIN_PASSWORD', 'Admin-12345');
        $userPassword = env('SEED_USER_PASSWORD', 'User-12345');

        User::updateOrCreate(['email' => 'admin@ss14.local'], [
            'name' => 'Администратор',
            'password' => Hash::make((string) config('demo.admin_password')),
            'role' => 'admin',
        ]);
        $demo = User::updateOrCreate(['email' => 'user@ss14.local'], [
            'name' => 'Демо-пользователь',
            'password' => Hash::make((string) config('demo.user_password')),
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
