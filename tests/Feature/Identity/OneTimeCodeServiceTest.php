<?php

namespace Tests\Feature\Identity;

use App\Support\Api\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Models\OneTimePassword;
use Modules\Identity\Models\User;
use Modules\Identity\Services\OneTimeCodeService;
use Tests\TestCase;

class OneTimeCodeServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_code_is_six_digits_bound_to_its_purpose_and_kept_per_purpose(): void
    {
        Cache::flush();
        $user = User::factory()->create();
        $service = app(OneTimeCodeService::class);

        $recovery = $service->issue($user, $user->email, VerificationPurpose::PasswordRecovery);
        $service->issue($user, $user->email, VerificationPurpose::EmailChange);

        $this->assertMatchesRegularExpression('/^\d{6}$/', $recovery);
        $this->assertSame(2, OneTimePassword::count());
        $this->assertNotSame($recovery, OneTimePassword::where('purpose', VerificationPurpose::PasswordRecovery)->value('password'));

        try {
            $service->verify($user, VerificationPurpose::EmailChange, $recovery);
            $this->fail('A code must not work for another purpose.');
        } catch (ApiException) {
            $this->assertSame(2, OneTimePassword::count());
        }

        $service->verify($user, VerificationPurpose::PasswordRecovery, $recovery);
        $this->assertSame(1, OneTimePassword::count());
    }
}
