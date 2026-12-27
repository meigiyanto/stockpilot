<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class PlatformAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = strtolower(trim((string) config('app.platform_admin_email')));

        if ($email === '') {
            return;
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $this->command?->warn('STOCKPILOT_ADMIN_EMAIL does not match an existing user. Register the account first, then run this seeder again.');

            return;
        }

        $user->forceFill(['is_platform_admin' => true])->save();
    }
}
