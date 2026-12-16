<?php

namespace Modules\Settings\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Settings\Http\Requests\UpdateSettingRequest;
use Modules\Settings\Http\Requests\UploadInvoiceSignatureRequest;
use Modules\Settings\Services\SettingsService;

class SettingsController extends Controller
{
    public function __construct(private SettingsService $settings) {}

    /**
     * List settings
     *
     * Every setting with its current value. Needs `settings.view`. The value of `payment_methods` is `null` unless the caller also has `settings.update_payment_methods`.
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success($this->settings->all($this->admin($request)));
    }

    /**
     * Change a setting
     *
     * Saves one setting by key. The value must be inside the setting's limits. Needs `settings.update`, or `settings.update_payment_methods` for payment-method keys. Audited with old and new value.
     *
     * @errors settings.unknown_key settings.out_of_limits
     */
    #[BodyParameter('value', description: 'The new value. Its type depends on the setting key: integer (inside the limits of the setting), boolean, string (or null; `support_email` must be an email, `support_whatsapp` 8 to 19 digits with an optional +), or for `payment_methods` an array of `{id, type, name{ar,en}, instructions{ar,en}, account_number, enabled}` (`id` is a UUID: leave it out for a new method, send it back to keep a method; `type` is `manual`; Arabic name and instructions required, English optional; name up to 100, instructions up to 1000, account number up to 255 characters).', required: true)]
    public function update(UpdateSettingRequest $request): JsonResponse
    {
        $key = (string) $request->route('key');
        $this->settings->update($this->admin($request), $key, $request->settingValue());

        return ApiResponse::success(['key' => $key, 'value' => $this->settings->value($key)]);
    }

    /**
     * Upload the invoice signature
     *
     * PNG or JPG, at most 2 MB, checked by file content. Old files are kept because issued invoices keep their signature. Needs `settings.update`.
     *
     * @errors settings.invalid_image
     */
    public function uploadInvoiceSignature(UploadInvoiceSignatureRequest $request): JsonResponse
    {
        return ApiResponse::success(['key' => 'invoice_signature', 'value' => $this->settings->uploadInvoiceSignature($this->admin($request), $request->file('image'))]);
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
