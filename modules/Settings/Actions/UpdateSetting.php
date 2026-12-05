<?php

namespace Modules\Settings\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\Mail;
use Modules\Admin\Enums\AdminStatus;
use Modules\Admin\Models\Admin;
use Modules\Settings\Mail\PaymentMethodsChangedMail;
use Modules\Settings\Settings;
use Modules\Settings\SettingsRegistry;

/**
 * Changes one setting: limits check, then Settings::set saves it with its audit entry,
 * then an alert goes to every Super Admin when payment method details change.
 */
class UpdateSetting
{
    public function __construct(private Settings $settings) {}

    public function handle(Admin $actor, string $key, mixed $value): void
    {
        $definition = SettingsRegistry::find($key) ?? throw new ApiException(ErrorCode::SettingsUnknownKey);

        if ($definition->type === 'int' && ($value < ($definition->min ?? PHP_INT_MIN) || $value > ($definition->max ?? PHP_INT_MAX))) {
            throw new ApiException(ErrorCode::SettingsOutOfLimits, meta: ['min' => $definition->min, 'max' => $definition->max]);
        }

        $this->settings->set($key, $value, $actor);

        if ($key === 'payment_methods') {
            Admin::role('super-admin')->where('status', AdminStatus::Active)->get()
                ->each(fn (Admin $superAdmin) => Mail::to($superAdmin)->queue(new PaymentMethodsChangedMail($actor->name)));
        }
    }
}
