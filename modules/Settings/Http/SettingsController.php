<?php

namespace Modules\Settings\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Settings\Actions\UpdateSetting;
use Modules\Settings\Actions\UploadInvoiceSignature;
use Modules\Settings\Http\Requests\UpdateSettingRequest;
use Modules\Settings\Settings;
use Modules\Settings\SettingsRegistry;

class SettingsController extends Controller
{
    public function index(Settings $settings): JsonResponse
    {
        return ApiResponse::success(array_values(array_map(fn ($d) => [
            'key' => $d->key,
            'type' => $d->type,
            'value' => $settings->get($d->key),
            'default' => $d->default,
            'min' => $d->min,
            'max' => $d->max,
            'permission' => $d->permission,
            'applies_to' => $d->appliesTo,
        ], SettingsRegistry::all())));
    }

    public function update(UpdateSettingRequest $request, UpdateSetting $action, Settings $settings): JsonResponse
    {
        $key = (string) $request->route('key');
        $action->handle($this->admin($request), $key, $request->settingValue());

        return ApiResponse::success(['key' => $key, 'value' => $settings->get($key)]);
    }

    public function uploadInvoiceSignature(Request $request, UploadInvoiceSignature $action): JsonResponse
    {
        $request->validate(['image' => ['required', 'file']]);

        return ApiResponse::success(['key' => 'invoice_signature', 'value' => $action->handle($this->admin($request), $request->file('image'))]);
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
