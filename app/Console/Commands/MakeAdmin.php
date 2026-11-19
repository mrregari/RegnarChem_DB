<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MakeAdmin extends Command
{
    protected $signature = 'user:admin {email : Адрес электронной почты} {--name=Администратор : Имя (для новой записи)} {--password= : Пароль (для новой записи; иначе будет сгенерирован)}';

    protected $description = 'Создаёт администратора или назначает администратором существующего пользователя';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Некорректный адрес электронной почты.');

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();
        if ($user) {
            $user->forceFill(['role' => 'admin'])->save();
            $this->info("Пользователь {$email} назначен администратором.");

            return self::SUCCESS;
        }

        $password = (string) ($this->option('password') ?: Str::random(16));
        User::create([
            'name' => (string) $this->option('name'),
            'email' => $email,
            'password' => Hash::make($password),
            'role' => 'admin',
        ]);
        $this->info("Создан администратор {$email}.");
        if (! $this->option('password')) {
            $this->warn("Сгенерированный пароль: {$password} (сохраните его, повторно он показан не будет).");
        }

        return self::SUCCESS;
    }
}
