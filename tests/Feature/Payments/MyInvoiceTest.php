<?php

namespace Tests\Feature\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Identity\Models\User;
use Modules\Notification\Services\NotificationTextRenderer;
use Modules\Payments\Models\Invoice;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Services\PaymentApprovalService;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * TC-E5-04-08 and TC-E5-06-08 to 10: the payment confirmed notification and the user's invoice endpoints.
 */
class MyInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
    }

    /**
     * The queue is `sync` in tests, so approving also runs the PDF job.
     */
    private function approveFor(User $user): Invoice
    {
        $request = PaymentRequest::factory()->create(['user_id' => $user->id]);
        app(PaymentApprovalService::class)->approve(Admin::factory()->create(), $request->id);

        return Invoice::where('payment_request_id', $request->id)->sole();
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($user));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function locales(): array
    {
        return ['arabic' => ['ar'], 'english' => ['en']];
    }

    #[DataProvider('locales')]
    public function test_t_c_e5_04_08_payment_confirmed_in_app_and_email_with_pdf_in_user_locale(string $locale): void
    {
        $user = User::factory()->create(['locale' => $locale]);

        $invoice = $this->approveFor($user);

        $notification = $user->notifications()->sole();
        $this->assertSame('payment_confirmed', $notification->data['event']);
        $text = app(NotificationTextRenderer::class)->render($notification->data, $locale);
        $this->assertStringContainsString($invoice->number, $text);
        $this->assertStringContainsString((string) $invoice->total, $text);
        $this->assertStringContainsString($invoice->package_name[$locale] ?? $invoice->package_name['ar'], $text);
        $this->assertSame($locale === 'en', preg_match('/^[A-Za-z]/', $text) === 1);
        $this->assertSame(1, DatabaseNotification::query()->count());

        /** @var list<Email> $mails */
        $mails = array_map(fn ($sent): Email => $sent->getOriginalMessage(), app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all());
        $this->assertCount(1, $mails);
        $this->assertSame($user->email, $mails[0]->getTo()[0]->getAddress());
        $this->assertSame(__('mail.payment_confirmed.subject', [], $locale), $mails[0]->getSubject());
        $this->assertStringContainsString($locale === 'ar' ? 'dir="rtl"' : 'dir="ltr"', (string) $mails[0]->getHtmlBody());
        $attachment = $mails[0]->getAttachments()[0];
        $this->assertSame($invoice->number.'.pdf', $attachment->getFilename());
        $this->assertStringStartsWith('%PDF', $attachment->getBody());
    }

    public function test_t_c_e5_06_08_owner_lists_and_downloads_own_invoices(): void
    {
        $owner = User::factory()->create(['locale' => 'en']);
        $first = $this->approveFor($owner);
        $second = $this->approveFor($owner);
        $this->approveFor(User::factory()->create());

        $list = $this->as($owner)->getJson('/api/v1/me/invoices?per_page=10')->assertOk();
        $this->assertSame([$second->id, $first->id], array_column($list->json('data'), 'id'));
        $list->assertJsonPath('data.0.number', $second->number)
            ->assertJsonPath('data.0.pdf_ready', true)
            ->assertJsonPath('data.0.discount', 0)
            ->assertJsonPath('data.0.method', $second->method_name['en'])
            ->assertJsonMissingPath('data.0.pdf_path')
            ->assertJsonMissingPath('data.0.signature_path');
        $this->assertSame(2, $list->json('meta.total'));

        $this->as($owner)->getJson("/api/v1/me/invoices/$first->id")->assertOk()->assertJsonPath('data.number', $first->number);

        $pdf = $this->as($owner)->get("/api/v1/me/invoices/$first->id/pdf")->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->streamedContent());
    }

    public function test_t_c_e5_06_09_pdf_not_ready_gets_409(): void
    {
        $owner = User::factory()->create();
        $invoice = $this->approveFor($owner);
        $invoice->update(['pdf_path' => null]);

        $this->as($owner)->getJson("/api/v1/me/invoices/$invoice->id/pdf")
            ->assertStatus(409)->assertJsonPath('code', 'payments.invoice_not_ready');
        $this->as($owner)->getJson("/api/v1/me/invoices/$invoice->id")->assertOk()->assertJsonPath('data.pdf_ready', false);
    }

    public function test_t_c_e5_06_10_another_users_invoice_gets_404(): void
    {
        $invoice = $this->approveFor(User::factory()->create());
        $stranger = User::factory()->create();

        $this->as($stranger)->getJson("/api/v1/me/invoices/$invoice->id")->assertNotFound();
        $this->as($stranger)->getJson("/api/v1/me/invoices/$invoice->id/pdf")->assertNotFound();
        $this->as($stranger)->getJson('/api/v1/me/invoices/999999/pdf')->assertNotFound();
        $this->as($stranger)->getJson('/api/v1/me/invoices')->assertOk()->assertJsonPath('meta.total', 0);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withoutToken()->getJson('/api/v1/me/invoices')->assertUnauthorized();
    }
}
