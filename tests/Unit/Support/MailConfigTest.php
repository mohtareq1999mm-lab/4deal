<?php

namespace Tests\Unit\Support;

use Illuminate\Support\Facades\Mail;
use Modules\Admin\Mail\AdminInvitationMail;
use Modules\Identity\Mail\AccountNoticeMail;
use Modules\Identity\Mail\PasswordChangedMail;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Settings\Mail\PaymentMethodsChangedMail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class MailConfigTest extends TestCase
{
    public function test_t_c_e1_09_05_code_mail_uses_high_queue(): void
    {
        $this->assertSame('high', (new VerificationCodeMail('123456'))->queue);
        $this->assertSame('high', (new AdminInvitationMail('inv', '123456'))->queue);
        $this->assertSame('high', (new PasswordChangedMail)->queue);
        $this->assertSame('high', (new AccountNoticeMail('email_changed'))->queue);
        $this->assertSame('default', (new PaymentMethodsChangedMail('Admin'))->queue);
    }

    public function test_t_c_e1_09_07_sender_comes_from_env(): void
    {
        $this->assertStringContainsString("env('MAIL_FROM_ADDRESS'", (string) file_get_contents(config_path('mail.php')));
        $this->assertStringContainsString("env('MAIL_FROM_NAME'", (string) file_get_contents(config_path('mail.php')));

        config(['mail.from' => ['address' => 'no-reply@4deal.test', 'name' => '4Deal']]);
        Mail::mailer('array')->to('a@example.test')->send(new VerificationCodeMail('123456'));

        /** @var Email $sent */
        $sent = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();

        $this->assertSame('no-reply@4deal.test', $sent->getFrom()[0]->getAddress());
        $this->assertSame('4Deal', $sent->getFrom()[0]->getName());
    }
}
