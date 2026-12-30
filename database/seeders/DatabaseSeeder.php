<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Jtech\Database\Seeder;
use Jtech\Support\Env;

/**
 * Seeder bawaan: membuat satu user admin bila belum ada.
 *
 * Email/password bisa dioverride lewat env SEED_ADMIN_EMAIL /
 * SEED_ADMIN_PASSWORD. Ganti password default sebelum production!
 */
class DatabaseSeeder extends Seeder
{
    protected ?string $connection = 'main';

    public function run(): void
    {
        $email = strtolower(trim((string) Env::get('SEED_ADMIN_EMAIL', 'admin@example.com')));
        $password = (string) Env::get('SEED_ADMIN_PASSWORD', 'password');

        if (User::where('email', $email)->first() !== null) {
            echo "  User admin {$email} sudah ada, dilewati.\n";
            return;
        }

        User::create([
            'name' => 'Administrator',
            'username' => 'admin',
            'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'role' => 'admin',
            'is_active' => true,
        ]);

        echo "  User admin {$email} dibuat.\n";
    }
}
