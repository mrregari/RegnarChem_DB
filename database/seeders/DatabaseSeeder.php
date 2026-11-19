<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\EquipmentLoadout;
use App\Models\Reagent;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Создаёт учётные записи для первого запуска и демонстрации.
     * Пароли задаются в .env (SEED_ADMIN_PASSWORD, SEED_USER_PASSWORD); смените их после установки.
     * Игровые данные загружаются отдельно: php artisan chemistry:sync --file=data.json (или автоматически, см. data:ensure).
     */
    public function run(): void
    {
        $adminPassword = env('SEED_ADMIN_PASSWORD', 'Admin-12345');
        $userPassword = env('SEED_USER_PASSWORD', 'User-12345');

        User::updateOrCreate(['email' => 'admin@ss14.local'], [
            'name' => 'Администратор',
            'password' => Hash::make($adminPassword),
            'role' => 'admin',
        ]);
        $demo = User::updateOrCreate(['email' => 'user@ss14.local'], [
            'name' => 'Демо-пользователь',
            'password' => Hash::make($userPassword),
            'role' => 'user',
        ]);

        // Две записи «на модерации», чтобы на защите было что одобрять.
        $reagentCategory = Category::firstOrCreate(['name' => 'Демо', 'type' => 'reagent'], ['description' => 'Категория для демонстрации']);
        Reagent::firstOrCreate(['name' => 'Демо: тестовый реагент', 'user_id' => $demo->id], [
            'description' => 'Запись для демонстрации модерации.',
            'color' => '#7bd6df',
            'effects' => 'Тестовый эффект',
            'category_id' => $reagentCategory->id,
            'status' => 'draft',
        ]);
        $equipmentCategory = Category::firstOrCreate(['name' => 'Демо', 'type' => 'equipment'], ['description' => 'Категория для демонстрации']);
        EquipmentLoadout::firstOrCreate(['name' => 'Демо: тестовый набор', 'user_id' => $demo->id], [
            'description' => 'Запись для демонстрации модерации.',
            'role' => 'Демонстрация',
            'category_id' => $equipmentCategory->id,
            'status' => 'draft',
        ]);

        $this->command?->info('Администратор: admin@ss14.local / пароль из SEED_ADMIN_PASSWORD (по умолчанию Admin-12345).');
        $this->command?->info('Пользователь: user@ss14.local / пароль из SEED_USER_PASSWORD (по умолчанию User-12345).');
    }
}
