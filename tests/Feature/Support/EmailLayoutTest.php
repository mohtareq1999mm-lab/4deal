<?php

namespace Tests\Feature\Support;

use App\Support\Mail\FailedJobAlertMail;
use App\Support\Mail\SearchAlertMail;
use Illuminate\Mail\Mailable;
use Modules\Admin\Mail\AdminInvitationMail;
use Modules\Ads\Mail\AdApprovedMail;
use Modules\Ads\Mail\AdExpiredMail;
use Modules\Ads\Mail\AdMovedMail;
use Modules\Ads\Mail\AdMoveSummaryMail;
use Modules\Ads\Mail\AdReinstatedMail;
use Modules\Ads\Mail\AdRejectedMail;
use Modules\Ads\Mail\AdRevisionApprovedMail;
use Modules\Ads\Mail\AdRevisionRejectedMail;
use Modules\Ads\Mail\AdSuspendedMail;
use Modules\Identity\Mail\AccountNoticeMail;
use Modules\Identity\Mail\PasswordChangedMail;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Payments\Mail\PaymentConfirmedMail;
use Modules\Payments\Mail\PaymentRejectedMail;
use Modules\Reviews\Mail\ReviewRejectedMail;
use Modules\Settings\Mail\PaymentMethodsChangedMail;
use Modules\Subscriptions\Mail\GiftReceivedMail;
use Modules\Subscriptions\Mail\SubscriptionAdsMail;
use Modules\Subscriptions\Mail\SubscriptionEndedMail;
use Modules\Subscriptions\Mail\SubscriptionEndingMail;
use Modules\Subscriptions\Mail\SubscriptionStartedMail;
use Tests\TestCase;

class EmailLayoutTest extends TestCase
{
    /**
     * Every mailable in the app, built for the given locale.
     *
     * @return array<string, Mailable>
     */
    private function mailables(string $locale): array
    {
        return [
            'verification' => new VerificationCodeMail('123456', $locale),
            'password changed' => new PasswordChangedMail($locale),
            'account notice' => new AccountNoticeMail('suspended', $locale),
            'invitation' => new AdminInvitationMail('invitation', '123456'),
            'payment methods' => new PaymentMethodsChangedMail('Admin', $locale),
            'ad approved' => new AdApprovedMail('Ad', $locale),
            'ad rejected' => new AdRejectedMail('Ad', 'reason', $locale),
            'revision approved' => new AdRevisionApprovedMail('Ad', 'edit', $locale),
            'revision rejected' => new AdRevisionRejectedMail('Ad', 'reason', 'correction', $locale, true),
            'ad moved' => new AdMovedMail('Ad', 'Cars', $locale),
            'ad move summary' => new AdMoveSummaryMail(2, 'Cars', $locale),
            'ad suspended' => new AdSuspendedMail('Ad', 'reason', 'manual', $locale),
            'ad reinstated' => new AdReinstatedMail('Ad', $locale),
            'ad expired' => new AdExpiredMail('Ad', $locale),
            'gift received' => new GiftReceivedMail('Gold', '2026-12-25', '2027-01-18', $locale),
            'subscription started' => new SubscriptionStartedMail('Gold', '2027-01-18', $locale),
            'subscription ending' => new SubscriptionEndingMail('Gold', '2027-01-18', 7, $locale),
            'subscription ended' => new SubscriptionEndedMail('Gold', $locale),
            'stopped ads' => new SubscriptionAdsMail('ads_returned', ['count' => 2, 'left' => 1, 'package' => 'Gold'], $locale),
            'payment confirmed' => new PaymentConfirmedMail('Gold', 500, 'INV-2026-000001', 'invoices/x.pdf', $locale),
            'payment rejected' => new PaymentRejectedMail('Gold', 'Blurry proof', $locale),
            'review rejected' => new ReviewRejectedMail('Ad', 'Remove the phone number', $locale),
            'failed job alert' => new FailedJobAlertMail('Job', 'boom', 2),
            'search alert' => new SearchAlertMail('down', 'Search is down.'),
        ];
    }

    public function test_t_c_e11_03_01_arabic_mail_renders_rtl_through_the_shared_layout(): void
    {
        foreach ($this->mailables('ar') as $name => $mail) {
            if ($mail instanceof FailedJobAlertMail || $mail instanceof SearchAlertMail) {
                continue; // Ops mail, English only.
            }
            $html = $mail->render();
            $this->assertStringContainsString('lang="ar" dir="rtl"', $html, $name);
            $this->assertStringContainsString('data-layout="4deal"', $html, $name);
        }
    }

    public function test_t_c_e11_03_02_english_mail_renders_ltr_through_the_shared_layout(): void
    {
        foreach ($this->mailables('en') as $name => $mail) {
            if ($mail instanceof AdminInvitationMail) {
                continue; // Admin mail is Arabic only.
            }
            $html = $mail->render();
            $this->assertStringContainsString('lang="en" dir="ltr"', $html, $name);
            $this->assertStringContainsString('data-layout="4deal"', $html, $name);
        }
    }

    public function test_the_paid_ad_rejected_mail_uses_the_shared_layout_and_says_where_the_place_went(): void
    {
        foreach (['ar' => 'dir="rtl"', 'en' => 'dir="ltr"'] as $locale => $direction) {
            $html = (new AdRejectedMail('Ad', 'reason', $locale, 'Gold', 2))->render();

            $this->assertStringContainsString($direction, $html);
            $this->assertStringContainsString('data-layout="4deal"', $html);
            $this->assertStringContainsString('Gold', $html);
            $this->assertStringContainsString('2', $html);
        }
    }

    public function test_t_c_e11_03_03_every_mailable_uses_the_shared_layout(): void
    {
        $found = [];
        foreach (['app', 'modules'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (str_ends_with($file->getFilename(), 'Mail.php') && str_contains($file->getPath(), DIRECTORY_SEPARATOR.'Mail')) {
                    $found[] = $file->getBasename('.php');
                }
            }
        }
        $covered = array_map(fn (Mailable $mail): string => class_basename($mail), $this->mailables('ar'));
        sort($found);
        sort($covered);
        $this->assertSame($found, $covered);

        foreach ($this->mailables('ar') as $name => $mail) {
            $this->assertStringContainsString('data-layout="4deal"', $mail->render(), $name);
        }
    }
}
