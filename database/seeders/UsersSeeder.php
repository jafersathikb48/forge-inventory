<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UsersSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('inventory.seeder_password');

        if (! $password) {
            throw new \RuntimeException('Set SEEDER_PASSWORD in .env before seeding users.');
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
