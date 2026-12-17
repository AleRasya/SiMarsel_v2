<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Role;
use Illuminate\Database\Seeder;
use RuntimeException;

class AccountSeeder extends Seeder
{
    /**
     * Seed the default admin account, since the app has no registration. An existing admin is left untouched;
     * rotate its password through the app instead.
     */
    public function run(): void
    {
        Account::firstOrCreate(
            ['username' => 'admin'],
            fn () => [
                'role_id' => Role::where('code_role', Role::ADMIN)->value('id'),
                'division_id' => null,
                'fullname' => 'Admin',
                'password' => env('SEED_ADMIN_PASSWORD') ?: throw new RuntimeException('Isi SEED_ADMIN_PASSWORD sebelum menjalankan seeder.'),
            ],
        );
    }
}
