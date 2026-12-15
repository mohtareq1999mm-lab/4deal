<?php

namespace Tests\Feature\Notification;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdMoveBatch;
use Modules\Ads\Models\AdRevision;
use Modules\Ads\Services\AdMoveService;
use Modules\Ads\Services\AdRetentionService;
use Modules\Ads\Services\AdReviewService;
use Modules\Ads\Services\SuspensionService;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Mail\PasswordChangedMail;
use Modules\Identity\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * TC-E11-02-01, 03, 04, 05 and 07: one notification per Ads event, in the app and by email, in the owner's language.
 */
class AdNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(CategoryTree::class)->forget();
    }

    private function owner(string $locale): User
    {
        return User::factory()->create(['locale' => $locale]);
    }

    private function leaf(): Category
    {
        return Category::factory()->childOf(Category::factory()->create())->create();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function locales(): array
    {
        return ['arabic' => ['ar'], 'english' => ['en']];
    }

    /**
     * @return list<Email> What the `array` mailer sent since the last flush.
     */
    private function sentMails(): array
    {
        return array_map(fn ($sent): Email => $sent->getOriginalMessage(), app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all());
    }

    /**
     * The owner got one app notification and one email for the event, both in their language; nobody else got any.
     */
    private function assertToldOnce(User $owner, string $event, string $locale): Email
    {
        $this->assertSame(1, DatabaseNotification::query()->count());
        $notification = $owner->notifications()->sole();
        $this->assertSame($event, $notification->data['event']);
        $this->assertSame($locale === 'en', preg_match('/^[A-Za-z]/', $notification->data['message']) === 1);

        $mails = $this->sentMails();
        $this->assertCount(1, $mails);
        $this->assertSame($owner->email, $mails[0]->getTo()[0]->getAddress());
        $this->assertSame(__('mail.'.preg_replace('/_final$/', '', $event).'.subject', [], $locale), $mails[0]->getSubject());
        app('mail.manager')->mailer('array')->getSymfonyTransport()->flush();

        return $mails[0];
    }

    #[DataProvider('locales')]
    public function test_t_c_e11_02_01_each_ad_event_sends_in_app_and_email_in_the_owner_locale(string $locale): void
    {
        $admin = Admin::factory()->create();
        $reviews = app(AdReviewService::class);
        $suspensions = app(SuspensionService::class);

        $owner = $this->owner($locale);
        $reviews->approve($admin, Ad::factory()->create(['user_id' => $owner->id, 'category_id' => $this->leaf()->id])->id);
        $this->assertToldOnce($owner, 'ad_approved', $locale);
        DatabaseNotification::query()->delete();

        $reviews->reject($admin, Ad::factory()->create(['user_id' => $owner->id])->id, 'reason');
        $this->assertToldOnce($owner, 'ad_rejected', $locale);
        DatabaseNotification::query()->delete();

        $live = Ad::factory()->live()->create(['user_id' => $owner->id]);
        $suspensions->suspend($admin, $live->id, 'reason', 'final');
        $this->assertToldOnce($owner, 'ad_suspended', $locale);
        DatabaseNotification::query()->delete();

        $suspensions->reinstate($admin, $live->id);
        $this->assertToldOnce($owner, 'ad_reinstated', $locale);
        DatabaseNotification::query()->delete();

        app(AdMoveService::class)->move($admin, $live->id, $this->leaf()->id);
        $this->assertToldOnce($owner, 'ad_moved', $locale);
    }

    public function test_t_c_e11_02_03_third_rejected_correction_says_the_suspension_is_final(): void
    {
        $admin = Admin::factory()->create();
        $owner = $this->owner('en');
        $ad = Ad::factory()->suspended()->create(['user_id' => $owner->id, 'correction_count' => 2]);
        AdRevision::factory()->create(['ad_id' => $ad->id, 'type' => 'correction', 'category_id' => $ad->category_id]);

        app(AdReviewService::class)->reject($admin, $ad->id, 'still wrong');

        $mail = $this->assertToldOnce($owner, 'ad_rejected_final', 'en');

        $this->assertStringContainsString('now final', $owner->notifications()->sole()->data['message']);
        $this->assertStringContainsString('suspension is now final', $mail->getHtmlBody());
    }

    public function test_a_first_rejected_correction_is_not_final(): void
    {
        $owner = $this->owner('en');
        $ad = Ad::factory()->suspended()->create(['user_id' => $owner->id, 'correction_count' => 0]);
        AdRevision::factory()->create(['ad_id' => $ad->id, 'type' => 'correction', 'category_id' => $ad->category_id]);

        app(AdReviewService::class)->reject(Admin::factory()->create(), $ad->id, 'wrong');

        $this->assertToldOnce($owner, 'ad_rejected', 'en');
    }

    public function test_t_c_e11_02_04_batch_move_sends_one_summary_per_owner(): void
    {
        $target = $this->leaf();
        $source = $this->leaf();
        [$first, $second] = [$this->owner('ar'), $this->owner('en')];
        $ads = [
            Ad::factory()->live()->create(['category_id' => $source->id, 'user_id' => $first->id]),
            Ad::factory()->live()->create(['category_id' => $source->id, 'user_id' => $first->id]),
            Ad::factory()->live()->create(['category_id' => $source->id, 'user_id' => $second->id]),
        ];
        $batch = AdMoveBatch::query()->create(['admin_id' => Admin::factory()->create()->id, 'status' => 'queued', 'target_category_id' => $target->id, 'ad_ids' => array_column($ads, 'id')]);

        app(AdMoveService::class)->runBatch($batch->id);

        $this->assertSame(2, DatabaseNotification::query()->count());
        $this->assertSame('ad_move_summary', $first->notifications()->sole()->data['event']);
        $this->assertSame('ad_move_summary', $second->notifications()->sole()->data['event']);
        $mails = $this->sentMails();
        $this->assertCount(2, $mails);
        $this->assertSame([$first->email, $second->email], array_map(fn (Email $mail): string => $mail->getTo()[0]->getAddress(), $mails));
        $this->assertStringContainsString('dir="rtl"', $mails[0]->getHtmlBody());
        $this->assertStringContainsString('dir="ltr"', $mails[1]->getHtmlBody());
    }

    public function test_t_c_e11_02_05_ad_expired_notifies_the_owner(): void
    {
        $owner = $this->owner('ar');
        Ad::factory()->live()->create(['user_id' => $owner->id, 'expires_at' => now()->subHour()]);
        Ad::factory()->live()->create();

        $this->assertSame(1, app(AdRetentionService::class)->expire());

        $this->assertSame(1, DatabaseNotification::query()->count());
        $this->assertSame('ad_expired', $owner->notifications()->sole()->data['event']);
        $this->assertToldOnce($owner, 'ad_expired', 'ar');
    }

    public function test_t_c_e11_02_07_account_and_security_mails_stay_email_only(): void
    {
        Mail::fake();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
        $user = User::factory()->create(['email' => 'sara@example.com', 'mobile' => '+201012345678', 'password' => 'kT7#vq91zLm', 'status' => UserStatus::Active]);
        $token = $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'kT7#vq91zLm'])->assertOk()->json('data.access_token');

        $this->withToken($token)->putJson('/api/v1/me/password', ['current_password' => 'kT7#vq91zLm', 'password' => 'nW4$pz82xQr'])->assertOk();

        Mail::assertQueued(PasswordChangedMail::class, fn ($mail): bool => $mail->hasTo($user->email));
        $this->assertSame(0, DatabaseNotification::query()->count());
    }
}
