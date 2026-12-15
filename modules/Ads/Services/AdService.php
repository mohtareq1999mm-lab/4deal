<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\MediaUpload;
use Modules\Ads\Repositories\AdRepository;
use Modules\Ads\Support\AdFieldValues;
use Modules\Ads\Support\AdMediaPlan;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryFieldValidator;
use Modules\Catalog\Services\CategoryPostingRules;
use Modules\Identity\Models\User;

/**
 * What an owner does with ads (E3-01): create one and read their own. Edit, replace, resubmit, pause and the rest are
 * added by later stages and call the same `AdInput`, `AllowanceService` and `CategoryPostingRules`.
 */
class AdService
{
    public function __construct(
        private AdRepository $ads,
        private AdInput $input,
        private AllowanceService $allowance,
        private CategoryPostingRules $posting,
        private CategoryFieldValidator $fields,
        private MediaUploadService $uploads,
    ) {}

    /**
     * Creates a pending ad on the free allowance (D5, D8, D44). Content and uploads are checked first, so a bad request
     * never reaches the locks; then one transaction locks the category row, takes a slot under the user row lock and
     * writes the ad, its values and its media. The ad is not public until it is approved.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     * @throws ApiException
     */
    public function create(User $user, array $input): Ad
    {
        $category = $this->posting->assertCanReceiveFreeAd((int) $input['category_id']);
        $clean = $this->input->validateFor($category, $input);
        $types = $this->fields->fieldTypes($category);
        $media = AdMediaPlan::of($clean, $types);
        $uploads = $this->uploads->verify($user, $category, array_keys($media['uploads']))->keyBy('id');
        $this->assertUploadsMatchTheirFields($uploads, $media['uploads']);

        return DB::transaction(function () use ($user, $category, $clean, $types, $media, $uploads): Ad {
            $this->posting->assertCanReceiveFreeAd($category->id);
            $this->allowance->takeSlot($user);

            $ad = $this->ads->create([
                'user_id' => $user->id,
                'category_id' => $category->id,
                'area_id' => $clean['area_id'],
                'status' => AdStatus::Pending,
                'source' => 'free',
                'title' => $clean['title'],
                'description' => $clean['description'],
                'price' => $clean['price'],
                'phone' => $clean['phone'],
                'whatsapp' => $clean['whatsapp'],
                'show_phone' => $clean['show_phone'],
                'show_whatsapp' => $clean['show_whatsapp'],
                'submitted_at' => now(),
            ]);
            $this->ads->addFieldValues($ad, AdFieldValues::toRows($types, $clean['values']));
            $this->ads->addMedia($ad, array_map(fn (array $row): array => AdMediaPlan::mediaRow($row, $uploads), $media['rows']));
            $this->uploads->attach($uploads->values(), $ad->id);

            return $this->ads->loadOwnerView($ad);
        });
    }

    /**
     * @return LengthAwarePaginator<int, Ad>
     */
    public function paginateOwned(User $user, ?string $status, int $perPage): LengthAwarePaginator
    {
        return $this->ads->paginateOwned($user->id, $status, $perPage);
    }

    /**
     * @throws ApiException
     */
    public function findOwned(User $user, int $adId): Ad
    {
        return $this->ads->findOwned($user->id, $adId) ?? throw new ApiException(ErrorCode::NotFound);
    }

    /**
     * An upload made for one field (or the gallery) cannot be used for another.
     *
     * @param  Collection<int, MediaUpload>  $uploads
     * @param  array<int, int|null>  $fieldOfUpload
     *
     * @throws ApiException
     */
    private function assertUploadsMatchTheirFields(Collection $uploads, array $fieldOfUpload): void
    {
        $wrong = [];

        foreach ($fieldOfUpload as $uploadId => $fieldId) {
            if ($uploads->get($uploadId)?->category_field_id !== $fieldId) {
                $wrong[$uploadId] = 'wrong_format';
            }
        }

        if ($wrong !== []) {
            throw new ApiException(ErrorCode::MediaInvalidUpload, ['uploads' => $wrong]);
        }
    }
}
