<?php

namespace Modules\Payments\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Notification\Notifications\AccountNotification;
use Modules\Payments\Mail\PaymentRejectedMail;

/**
 * An Admin rejected the user's payment request: the package and the reason, in the app and by email (D15).
 */
class PaymentRejectedNotification extends AccountNotification
{
    /**
     * @param  array<string, string>  $packageName  Package name by locale.
     */
    public function __construct(public array $packageName, public string $reason)
    {
        parent::__construct();
    }

    protected function event(): string
    {
        return 'payment_rejected';
    }

    protected function mailable(string $locale): Mailable
    {
        return new PaymentRejectedMail($this->localized($this->packageName, $locale), $this->reason, $locale);
    }

    protected function params(): array
    {
        return ['package' => $this->packageName, 'reason' => $this->reason];
    }
}
