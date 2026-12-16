<?php

namespace Modules\Ads\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Modules\Ads\Http\Requests\CreateUploadsRequest;
use Modules\Ads\Services\MediaUploadService;
use Modules\Identity\Models\User;

class MediaUploadController extends Controller
{
    public function __construct(private MediaUploadService $uploads) {}

    /**
     * Get presigned upload URLs
     *
     * Send the category, the field (`field_id`, or null for the gallery) and the planned files (`kind`, `size` in bytes, `mime`). The count, size and format are checked against the limits of that field (`GET /categories/{id}/form` shows them). Each file gets an `upload_id` and a presigned `PUT` URL valid for 10 minutes. Then:
     *
     * 1. Send each file with `PUT {url}`, the raw bytes as the body and the returned `headers` (Scalar cannot try this step: it goes to storage, not to this API).
     * 2. Send the `upload_id`s when you create or edit the ad. The server checks that each file is yours, not used yet, stored, within the size limit and a real JPG, PNG, WebP or MP4 (by its first bytes, not by what you declared). A failed file gives 422 `media.invalid_upload` (the reason of each id is under `errors.uploads`) and is deleted.
     * 3. A file not attached to an ad within 24 hours is deleted. A file of a rejected revision is deleted after 7 days.
     *
     * For a new paid ad also send `subscription_id`: the count is then checked against the limit of the ad's next place in that subscription. A limit of 0 files blocks uploads and YouTube links alike. See `docs/epic-3/api/media.md`.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission. Throttled: 20 requests a minute per user.
     *
     * **Errors**
     *
     * - 422 `validation.failed`: too many files, a file over the size limit, a format that is not allowed, or an unknown category or field (`errors.files`, `errors.files.0.size`, `errors.field_id`).
     * - 422 `catalog.category_not_postable`: the category is not a leaf subcategory.
     * - 404 `http.not_found`: `subscription_id` is not one of yours.
     * - 409 `subscriptions.not_started`, `subscriptions.ended`: the subscription cannot take a new ad.
     * - 401 `auth.unauthenticated`: no valid user token.
     * - 429 `http.too_many_requests`: more than 20 requests in a minute.
     *
     * **Tests:** TC-E3-01-08, TC-E3-01-09, TC-E3-01-12, TC-E3-01-14.
     *
     * @errors validation.failed catalog.category_not_postable subscriptions.not_started subscriptions.ended http.not_found
     */
    #[Response(200, 'One entry per planned file, in the order sent: `upload_id`, `method` (PUT), `url`, `headers` to send with the PUT, and `expires_at`.')]
    public function store(CreateUploadsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('api');
        $validated = $request->validated();

        return ApiResponse::success(['uploads' => $this->uploads->issue($user, $validated['category_id'], $validated['field_id'] ?? null, $validated['files'], $validated['subscription_id'] ?? null)]);
    }
}
