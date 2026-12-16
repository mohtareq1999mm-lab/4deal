<?php

namespace Modules\Payments\Notifications;

use Illuminate\Mail\Mailable;
use LogicException;
use Modules\Notification\Notifications\AccountNotification;

/**
 * A user sent a payment request: told to the Admins who may review it, in the app only (D19).
 */
class PaymentRequestSubmittedNotification extends AccountNotification
{
    /**
     * @param  array<string, string>  $packageName  Package name by locale.
     */
    public function __construct(public array $packageName, public int $total, public string $userName)
    {
        parent::__construct();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    protected function event(): string
    {
        return 'payment_request_submitted';
    }

    protected function mailable(string $locale): Mailable
    {
        throw new LogicException('A new payment request is told to Admins in the app only (D19).');
    }

    protected function params(): array
    {
        return ['package' => $this->packageName, 'total' => $this->total, 'user' => $this->userName];
    }
}
