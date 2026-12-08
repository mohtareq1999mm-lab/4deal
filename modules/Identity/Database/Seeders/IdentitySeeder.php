<?php

namespace Modules\Identity\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Identity\Actions\RecordLegalAcceptances;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;

class IdentitySeeder extends Seeder
{
    public function run(RecordLegalAcceptances $acceptances): void
    {
        $accounts = [
            [
                'email' => 'user@4deal.test',
                'name' => 'أحمد محمد',
                'mobile' => '+201012345678',
                'password' => 'Password#12345',
                'status' => UserStatus::Active,
                'locale' => 'ar',
                'activated_at' => now(),
                'email_verified_at' => now(),
                'pending_expires_at' => null,
            ],
            [
                'email' => 'english@4deal.test',
                'name' => 'English User',
                'mobile' => '+201112345678',
                'password' => 'Password#12345',
                'status' => UserStatus::Active,
                'locale' => 'en',
                'activated_at' => now(),
                'email_verified_at' => now(),
                'pending_expires_at' => null,
            ],
            [
                'email' => 'pending@4deal.test',
                'name' => 'Pending User',
                'mobile' => '+201212345678',
                'password' => 'Password#12345',
                'status' => UserStatus::Pending,
                'locale' => 'ar',
                'activated_at' => null,
                'email_verified_at' => null,
                'pending_expires_at' => now()->addHours(48),
            ],
            [
                'email' => 'suspended@4deal.test',
                'name' => 'Suspended User',
                'mobile' => '+201512345678',
                'password' => 'Password#12345',
                'status' => UserStatus::Suspended,
                'locale' => 'ar',
                'activated_at' => now()->subDays(5),
                'email_verified_at' => now()->subDays(5),
                'pending_expires_at' => null,
            ],
            [
                'email' => 'google@4deal.test',
                'name' => 'Google User',
                'mobile' => null,
                'google_sub' => 'google-sub-demo-1',
                'password' => null,
                'status' => UserStatus::Active,
                'locale' => 'ar',
                'activated_at' => now(),
                'email_verified_at' => now(),
                'pending_expires_at' => null,
            ],
        ];

        foreach ($accounts as $data) {
            if (User::where('email', $data['email'])->exists()) {
                continue;
            }

            $user = new User;
            $user->forceFill($data)->save();

            if ($user->status === UserStatus::Active) {
                $acceptances->handle($user);
            }
        }
    }
}
