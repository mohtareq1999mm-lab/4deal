<?php

namespace Modules\Settings\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\Admin\Enums\AdminStatus;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Settings\Mail\PaymentMethodsChangedMail;
use Modules\Settings\Models\Setting;
use Modules\Settings\Settings;
use Modules\Settings\SettingsRegistry;

/**
 * Changes one setting: limits check, save, audit entry, and an alert to every Super Admin
 * when payment method details change.
 */
class UpdateSetting
{
    public function __construct(private Settings $settings, private AuditLogger $audit) {}

    public function handle(Admin $actor, string $key, mixed $value): void
    {
        $definition = SettingsRegistry::find($key) ?? throw new ApiException(ErrorCode::SettingsUnknownKey);

        if ($definition->type === 'int' && ($value < ($definition->min ?? PHP_INT_MIN) || $value > ($definition->max ?? PHP_INT_MAX))) {
            throw new ApiException(ErrorCode::SettingsOutOfLimits, meta: ['min' => $definition->min, 'max' => $definition->max]);
        }

        DB::transaction(function () use ($actor, $key, $value): void {
            $old = $this->settings->get($key);
            $this->settings->set($key, $value, $actor->id);
            $this->audit->log('setting.updated', Setting::where('key', $key)->firstOrFail(), ['value' => $old], ['key' => $key, 'value' => $value], actor: $actor);
        });

        if ($key === 'payment_methods') {
            Admin::role('super-admin')->where('status', AdminStatus::Active)->get()
                ->each(fn (Admin $superAdmin) => Mail::to($superAdmin)->queue(new PaymentMethodsChangedMail($actor->name)));
        }
    }
}
