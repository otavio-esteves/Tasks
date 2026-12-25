<?php

namespace Database\Seeders;

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DevelopmentAccountSeeder extends Seeder
{
    public function run(): void
    {
        $team = Team::firstOrCreate(['name' => 'Operações'], ['slug' => Str::slug('Operações')]);
        $user = User::query()->firstOrNew(['email' => 'test@example.com']);
        $user->forceFill([
            'name' => 'Test User',
            'password' => Hash::make('password'),
            'team_id' => $team->id,
            'email_verified_at' => now(),
        ])->save();
    }
}
