<?php

namespace Modules\Settings\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Admin\Models\Admin;
use Modules\Admin\Repositories\AdminRepository;
use Modules\Authorization\Services\RoleService;
use Modules\Settings\Mail\PaymentMethodsChangedMail;
use Modules\Settings\Settings;
use Modules\Settings\SettingsRegistry;

/**
 * Admin-side settings: the list, one change at a time, and the invoice signature image.
 * Settings::set saves a value with its audit entry; this service adds the limits check and the payment-methods alert.
 */
class SettingsService
{
    public const MAX_SIGNATURE_KB = 2048;

    public function __construct(private Settings $settings, private AdminRepository $admins) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return array_values(array_map(fn ($d) => [
            'key' => $d->key,
            'type' => $d->type,
            'value' => $this->settings->get($d->key),
            'default' => $d->default,
            'min' => $d->min,
            'max' => $d->max,
            'permission' => $d->permission,
            'applies_to' => $d->appliesTo,
        ], SettingsRegistry::all()));
    }

    public function value(string $key): mixed
    {
        return $this->settings->get($key);
    }

    /**
     * Changes one setting, then alerts every active Super Admin when the payment methods change.
     */
    public function update(Admin $actor, string $key, mixed $value): void
    {
        $definition = SettingsRegistry::find($key) ?? throw new ApiException(ErrorCode::SettingsUnknownKey);

        if ($definition->type === 'int' && ($value < ($definition->min ?? PHP_INT_MIN) || $value > ($definition->max ?? PHP_INT_MAX))) {
            throw new ApiException(ErrorCode::SettingsOutOfLimits, meta: ['min' => $definition->min, 'max' => $definition->max]);
        }

        $this->settings->set($key, $value, $actor);

        if ($key === 'payment_methods') {
            $this->admins->activeWithRole(RoleService::SUPER_ADMIN)
                ->each(fn (Admin $superAdmin) => Mail::to($superAdmin)->queue(new PaymentMethodsChangedMail($actor->name)));
        }
    }

    /**
     * Stores the invoice signature on the private local disk. PNG or JPG only, by file content, never SVG.
     * Old files stay: an issued invoice keeps the signature it had. Returns the stored path.
     */
    public function uploadInvoiceSignature(Admin $actor, UploadedFile $file): string
    {
        $extension = ['image/png' => 'png', 'image/jpeg' => 'jpg'][(string) $file->getMimeType()] ?? null;

        if ($extension === null || $file->getSize() > self::MAX_SIGNATURE_KB * 1024) {
            throw new ApiException(ErrorCode::SettingsInvalidImage);
        }

        $path = Storage::disk('local')->putFileAs('invoice-signatures', $file, Str::uuid().'.'.$extension);
        $this->update($actor, 'invoice_signature', $path);

        return $path;
    }
}
