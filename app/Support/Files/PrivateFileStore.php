<?php

namespace App\Support\Files;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The one place that writes and reads files of the `private` disk: payment proofs, invoice signatures and (later) invoice
 * PDFs. It checks the type by the file's first bytes, gives every file a new UUID path and streams it. It has no delete:
 * these files are payment records and are never removed (D22). The Ads presigned media flow is separate.
 */
class PrivateFileStore
{
    private const DISK = 'private';

    /**
     * The extension for the file when its first bytes show an allowed type and it is not over the size limit, else null.
     *
     * @param  array<string, string>  $allowed  mime type => extension
     */
    public function extensionOf(UploadedFile $file, array $allowed, int $maxKilobytes): ?string
    {
        if ($file->getSize() > $maxKilobytes * 1024) {
            return null;
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());

        return $allowed[$mime] ?? null;
    }

    /**
     * Stores the file under `$directory` with a new UUID name and returns its path.
     *
     * @throws ApiException 500 `server.error` when the disk refuses the write
     */
    public function put(UploadedFile $file, string $directory, string $extension): string
    {
        $path = Storage::disk(self::DISK)->putFileAs($directory, $file, Str::uuid().'.'.$extension);

        return $path === false ? throw new ApiException(ErrorCode::ServerError) : $path;
    }

    /**
     * Streams a stored file; the browser may not guess another type.
     *
     * @throws ApiException 404 when the file is missing
     */
    public function stream(string $path): Response
    {
        $disk = Storage::disk(self::DISK);

        if (! $disk->exists($path)) {
            throw new ApiException(ErrorCode::NotFound);
        }

        return $disk->response($path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
