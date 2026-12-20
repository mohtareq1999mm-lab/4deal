<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use finfo;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\MediaUpload;
use Modules\Ads\Repositories\MediaUploadRepository;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryPostingRules;
use Modules\Catalog\Services\MediaRules;
use Modules\Identity\Models\User;
use Modules\Subscriptions\Services\SubscriptionService;

/**
 * Presigned uploads (D37, D38): plan a file and get a URL, then check the stored object before it is attached. A
 * presigned PUT cannot cap the size and the client sets `Content-Type`, so size and the first bytes are checked here.
 */
class MediaUploadService
{
    public const URL_MINUTES = 10;

    private const EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4'];

    public function __construct(
        private MediaUploadRepository $uploads,
        private MediaRules $media,
        private CategoryPostingRules $posting,
        private SubscriptionService $subscriptions,
    ) {}

    /**
     * Checks the planned files against the limits of the target (the gallery when `$fieldId` is null) and issues one
     * presigned PUT URL per file.
     *
     * @param  list<array{kind: string, size: int, mime: string}>  $files
     * @return list<array{upload_id: int, method: string, url: string, headers: array<string, mixed>, expires_at: string}>
     *
     * @throws ValidationException
     * @throws ApiException
     */
    public function issue(User $user, int $categoryId, ?int $fieldId, array $files, ?int $subscriptionId = null): array
    {
        $category = $this->posting->assertCanKeepAd($categoryId);

        $target = $this->media->target($category, $fieldId)
            ?? throw ValidationException::withMessages(['field_id' => [__('validation.exists', ['attribute' => 'field id'])]]);

        // shortcut: a paid ad's count is planned only for a new ad (its next place); an edit or a move is checked when the ad is written.
        $caps = null;

        if ($subscriptionId !== null) {
            $subscription = $this->subscriptions->findForNewAd($user, $subscriptionId);
            $position = $this->subscriptions->nextPosition($subscription);
            $caps = $position === null ? null : $subscription->mediaCaps($position);
        }

        Validator::make(['files' => $files], $this->media->plannedFileRules($target['type'], $this->media->withCap($target['type'], $target['settings'], $caps)))->validate();

        $expiresAt = now()->addMinutes(self::URL_MINUTES);
        $issued = [];

        foreach ($files as $file) {
            $path = 'uploads/'.$user->id.'/'.Str::uuid().'.'.self::EXTENSIONS[$file['mime']];
            $upload = $this->uploads->create([
                'user_id' => $user->id,
                'path' => $path,
                'kind' => $file['kind'],
                'declared_size' => $file['size'],
                'declared_mime' => $file['mime'],
                'category_field_id' => $fieldId,
                'expires_at' => $expiresAt,
            ]);
            ['url' => $url, 'headers' => $headers] = Storage::disk('media')->temporaryUploadUrl($path, $expiresAt, ['ContentType' => $file['mime']]);

            $issued[] = ['upload_id' => $upload->id, 'method' => 'PUT', 'url' => $url, 'headers' => $headers, 'expires_at' => $expiresAt->toIso8601String()];
        }

        return $issued;
    }

    /**
     * Checks each upload before the ad is written: it belongs to the user, is not attached, exists, its real size is
     * within the limit and its first bytes match an allowed format. A stored file that fails is deleted; another
     * user's file and a file already in use are never touched. Refuses with 422 `media.invalid_upload`, the reason of
     * each id under `errors.uploads`.
     *
     * @param  list<int>  $uploadIds
     * @return Collection<int, MediaUpload>
     *
     * @throws ApiException
     */
    public function verify(User $user, Category $category, array $uploadIds): Collection
    {
        $uploadIds = array_values(array_unique($uploadIds));
        $found = $this->uploads->findMany($uploadIds)->keyBy('id');
        $refused = [];

        foreach ($uploadIds as $id) {
            $upload = $found->get($id);

            if ($upload === null || $upload->user_id !== $user->id) {
                $refused[$id] = 'unknown';
            } elseif ($upload->attached_at !== null) {
                $refused[$id] = 'attached';
            } elseif (($problem = $this->storedProblemOf($upload, $category)) !== null) {
                $this->discard($upload);
                $refused[$id] = $problem;
            }
        }

        if ($refused !== []) {
            throw new ApiException(ErrorCode::MediaInvalidUpload, ['uploads' => $refused]);
        }

        return $found->values();
    }

    /**
     * Marks verified uploads as used by an ad, or by a revision of it (D39: this is what the reference check reads).
     *
     * Uploads that were unattached when verified are claimed with a conditional UPDATE; if another request got one
     * first, refuses with 422 `media.invalid_upload` so the caller's transaction rolls back. Uploads already tied to
     * the ad or its open revision are re-pointed as before.
     *
     * @param  Collection<int, MediaUpload>  $uploads
     *
     * @throws ApiException
     */
    public function attach(Collection $uploads, ?int $adId = null, ?int $adRevisionId = null): void
    {
        [$fresh, $reused] = $uploads->partition(fn (MediaUpload $upload): bool => $upload->attached_at === null);

        if ($fresh->isNotEmpty() && $this->uploads->claimUnattached($fresh->modelKeys(), $adId, $adRevisionId) !== $fresh->count()) {
            throw new ApiException(ErrorCode::MediaInvalidUpload, ['uploads' => $fresh->mapWithKeys(fn (MediaUpload $upload): array => [$upload->id => 'attached'])->all()]);
        }

        if ($reused->isNotEmpty()) {
            $this->uploads->markAttached($reused->modelKeys(), $adId, $adRevisionId);
        }
    }

    /**
     * Deletes the object and the row of an upload that failed its check or is past its time. Callers run the
     * reference check first.
     */
    public function discard(MediaUpload $upload): void
    {
        Storage::disk('media')->delete($upload->path);
        $this->uploads->delete($upload);
    }

    /**
     * Presigned PUT for one Admin home banner (Epic 8 D19): an upload of kind `banner`, same storage, same limits as any
     * image and the same 24-hour cleanup when nothing attaches it.
     *
     * @param  array{size: int, mime: string}  $file
     * @return array{upload_id: int, method: string, url: string, headers: array<string, mixed>, expires_at: string}
     *
     * @throws ValidationException
     */
    public function issueBanner(Admin $admin, array $file): array
    {
        $file['kind'] = 'image';
        Validator::make(['files' => [$file]], $this->media->plannedFileRules('images', ['max_files' => 1]))->validate();

        $expiresAt = now()->addMinutes(self::URL_MINUTES);
        $path = 'uploads/admin-'.$admin->id.'/'.Str::uuid().'.'.self::EXTENSIONS[$file['mime']];
        $upload = $this->uploads->create(['admin_id' => $admin->id, 'path' => $path, 'kind' => 'banner', 'declared_size' => $file['size'], 'declared_mime' => $file['mime'], 'expires_at' => $expiresAt]);
        ['url' => $url, 'headers' => $headers] = Storage::disk('media')->temporaryUploadUrl($path, $expiresAt, ['ContentType' => $file['mime']]);

        return ['upload_id' => $upload->id, 'method' => 'PUT', 'url' => $url, 'headers' => $headers, 'expires_at' => $expiresAt->toIso8601String()];
    }

    /**
     * Checks a banner upload before a home section uses it, as `verify` does for an ad: it is the Admin's own, of kind
     * `banner`, not used yet, stored, within the size limit and a real JPG, PNG or WebP. A stored file that fails is
     * deleted. Refuses with 422 `media.invalid_upload`.
     *
     * @throws ApiException
     */
    public function verifyBanner(Admin $admin, int $uploadId): MediaUpload
    {
        $upload = $this->uploads->findMany([$uploadId])->first();
        $problem = $upload === null || $upload->admin_id !== $admin->id || $upload->kind !== 'banner' ? 'unknown' : ($upload->attached_at !== null ? 'attached' : $this->storedProblem($upload, 'images', []));

        if ($problem !== null) {
            if ($upload !== null && $upload->admin_id === $admin->id && $upload->attached_at === null && $problem !== 'unknown') {
                $this->discard($upload);
            }

            throw new ApiException(ErrorCode::MediaInvalidUpload, ['uploads' => [$uploadId => $problem]]);
        }

        return $upload;
    }

    private function storedProblemOf(MediaUpload $upload, Category $category): ?string
    {
        $target = $this->media->target($category, $upload->category_field_id);

        return $target === null ? 'wrong_format' : $this->storedProblem($upload, $target['type'], $target['settings']);
    }

    /**
     * @param  array<string, mixed>  $settings  The field's own settings.
     */
    private function storedProblem(MediaUpload $upload, string $type, array $settings): ?string
    {
        $disk = Storage::disk('media');

        if (! $disk->exists($upload->path)) {
            return 'missing';
        }

        $size = $disk->size($upload->path);

        if ($size > $this->media->limits($type, $settings)['max_size_mb'] * 1024 * 1024) {
            return 'too_large';
        }

        $stream = $disk->readStream($upload->path);
        $head = is_resource($stream) ? (string) fread($stream, 4096) : '';

        if (is_resource($stream)) {
            fclose($stream);
        }

        return in_array((new finfo(FILEINFO_MIME_TYPE))->buffer($head), $this->media->allowedMimes($type), true) ? null : 'wrong_format';
    }
}
