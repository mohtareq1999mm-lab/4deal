<?php

namespace Modules\Settings\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Admin\Models\Admin;

/**
 * Stores the invoice signature on the private local disk. PNG or JPG only, by file content, never SVG.
 * Old files stay: an issued invoice keeps the signature it had.
 */
class UploadInvoiceSignature
{
    public const MAX_KB = 2048;

    public function __construct(private UpdateSetting $update) {}

    public function handle(Admin $actor, UploadedFile $file): string
    {
        $extension = ['image/png' => 'png', 'image/jpeg' => 'jpg'][(string) $file->getMimeType()] ?? null;

        if ($extension === null || $file->getSize() > self::MAX_KB * 1024) {
            throw new ApiException(ErrorCode::SettingsInvalidImage);
        }

        $path = Storage::disk('local')->putFileAs('invoice-signatures', $file, Str::uuid().'.'.$extension);
        $this->update->handle($actor, 'invoice_signature', $path);

        return $path;
    }
}
