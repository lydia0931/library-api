<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::create([
            'name'              => 'Library Owner',
            'email'             => 'owner@library.com',
            'phone'             => '0900000000',
            'password'          => '123456',
            'role'              => 'owner',
            'email_verified_at' => now(),
        ]);
    }
}