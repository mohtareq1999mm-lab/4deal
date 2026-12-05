<?php

namespace Modules\Settings\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Settings\Http\Requests\UpdateSettingRequest;
use Modules\Settings\Http\Requests\UploadInvoiceSignatureRequest;
use Modules\Settings\Services\SettingsService;

class SettingsController extends Controller
{
    public function __construct(private SettingsService $settings) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success($this->settings->all());
    }

    public function update(UpdateSettingRequest $request): JsonResponse
    {
        $key = (string) $request->route('key');
        $this->settings->update($this->admin($request), $key, $request->settingValue());

        return ApiResponse::success(['key' => $key, 'value' => $this->settings->value($key)]);
    }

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
