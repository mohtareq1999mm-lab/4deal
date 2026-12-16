<?php

namespace Modules\Payments\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Notification\Notifications\AccountNotification;
use Modules\Payments\Mail\PaymentConfirmedMail;

/**
 * An Admin approved the user's payment: the package, the amount and the invoice number, in the app and by email with
 * the invoice PDF attached (D15). Sent once per invoice through `ReminderService::sendOnce`.
 */
class PaymentConfirmedNotification extends AccountNotification
{
    /**
     * @param  array<string, string>  $packageName  Package name by locale.
     * @param  string  $pdfPath  The invoice PDF on the private disk.
     */
    public function __construct(public array $packageName, public int $total, public string $number, public string $pdfPath)
    {
        parent::__construct();
    }

    protected function event(): string
    {
        return 'payment_confirmed';
    }

    protected function mailable(string $locale): Mailable
    {
        return new PaymentConfirmedMail($this->localized($this->packageName, $locale), $this->total, $this->number, $this->pdfPath, $locale);
    }

    protected function params(): array
    {
        return ['package' => $this->packageName, 'total' => $this->total, 'number' => $this->number];
    }
}
