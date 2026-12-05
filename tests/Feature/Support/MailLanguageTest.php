<?php

namespace Tests\Feature\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Modules\Admin\Mail\AdminInvitationMail;
use Modules\Admin\Models\Admin;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Identity\Models\User;
use Tests\TestCase;

class MailLanguageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['api.pwnedpasswords.com/*' => Http::response(''), '*' => Http::response(['success' => true])]);
    }

    public function test_t_c_e1_09_06_mail_language_and_admin_arabic_only(): void
    {
        Mail::fake();
        $user = User::factory()->create(['status' => UserStatus::Pending, 'locale' => 'en', 'pending_expires_at' => now()->addDay()]);
        $admin = Admin::factory()->create();

        // A user's code mail follows the saved language, even when the screen asks for Arabic.
        $this->postJson('/api/v1/auth/resend-code', ['email' => $user->email, 'purpose' => 'registration'], ['Accept-Language' => 'ar'])->assertNoContent();
        Mail::assertQueued(VerificationCodeMail::class, fn (VerificationCodeMail $mail) => $mail->locale === 'en' && $mail->hasTo($user->email));

        // An Admin's mail is Arabic only, even when the request asks for English.
        $this->postJson('/api/v1/admin/auth/login', ['email' => $admin->email, 'password' => 'Password#12345', 'captcha_token' => 'ok'], ['Accept-Language' => 'en'])->assertOk();
        Mail::assertQueued(VerificationCodeMail::class, fn (VerificationCodeMail $mail) => $mail->locale === 'ar' && $mail->hasTo($admin->email));

        $this->assertSame('ar', (new AdminInvitationMail('invitation', '123456'))->locale);
        (new VerificationCodeMail('123456', 'en'))->assertHasSubject('Your verification code');
        (new VerificationCodeMail('123456', 'ar'))->assertHasSubject('رمز التحقق الخاص بك');
        (new AdminInvitationMail('invitation', '123456'))->assertSeeInHtml('dir="rtl"', false);
    }
}
