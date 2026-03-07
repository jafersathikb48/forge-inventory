<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class UsersSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('inventory.seeder_password');

        if (!$password) {
            if (app()->environment('production')) {
                throw new \RuntimeException('Set SEEDER_PASSWORD in .env before seeding users in production.');
            }

            // Local development convenience only
            $password = 'password';
        }

        $passwordHash = Hash::make($password);

        // SUPER ADMIN (Owner)
        $owner = User::updateOrCreate(
            ['email' => 'owner@forge-inventory.local'],
            [
                'name' => 'Owner (Super Admin)',
                'password' => $passwordHash,
                'is_owner' => true,
                'telegram_chat_id' => null,
                'telegram_is_group' => false,
                'ownership_transferred_at' => null,
            ]
        );
        $owner->syncRoles(['Super Admin']);

        // ADMIN
        $admin = User::updateOrCreate(
            ['email' => 'admin@forge-inventory.local'],
            [
                'name' => 'Admin User',
                'password' => $passwordHash,
                'is_owner' => false,
                'telegram_chat_id' => null,
                'telegram_is_group' => false,
                'ownership_transferred_at' => null,
            ]
        );
        $admin->syncRoles(['Admin']);

        // OPERATOR
        $operator = User::updateOrCreate(
            ['email' => 'operator@forge-inventory.local'],
            [
                'name' => 'Operator User',
                'password' => $passwordHash,
                'is_owner' => false,
                'telegram_chat_id' => null,
                'telegram_is_group' => false,
                'ownership_transferred_at' => null,
            ]
        );
        $operator->syncRoles(['Operator']);
    }
}
