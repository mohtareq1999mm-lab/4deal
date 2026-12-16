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
use Modules\Subscriptions\Services\SubscriptionService;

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
        private SubscriptionService $subscriptions,
    ) {}

    /**
     * Creates a pending ad (D5, D8, D44). Without `subscription_id` it takes a free slot under the user row lock. With
     * it, it is a paid ad (Epic 4 D6): the subscription is the user's own and started, the category may be one it
     * unlocks, the media counts follow its limits, and the ad takes the lowest free place under the subscription row
     * lock. Content and uploads are checked first, so a bad request never reaches the locks; then one transaction locks
     * the category row, takes the slot or place and writes the ad, its values and its media. The ad is not public until
     * it is approved.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     * @throws ApiException
     */
    public function create(User $user, array $input): Ad
    {
        $subscription = isset($input['subscription_id']) ? $this->subscriptions->findForNewAd($user, (int) $input['subscription_id']) : null;
        $unlocked = $subscription === null ? [] : $subscription->unlocked_category_ids;
        $category = $this->posting->assertCanReceiveAd((int) $input['category_id'], $unlocked);
        $expectedPosition = $subscription === null ? null : $this->subscriptions->nextPosition($subscription);
        $clean = $this->input->validateFor($category, $input, $expectedPosition === null ? null : $subscription->mediaCaps($expectedPosition));
        $types = $this->fields->fieldTypes($category);
        $media = AdMediaPlan::of($clean, $types);
        $uploads = $this->uploads->verify($user, $category, array_keys($media['uploads']))->keyBy('id');
        $this->assertUploadsMatchTheirFields($uploads, $media['uploads']);

        return DB::transaction(function () use ($user, $category, $clean, $types, $media, $uploads, $subscription, $unlocked, $expectedPosition, $input): Ad {
            $this->posting->assertCanReceiveAd($category->id, $unlocked);
            $position = null;

            if ($subscription === null) {
                $this->allowance->takeSlot($user);
            } else {
                [$locked, $position] = $this->subscriptions->claimPlace($user, $subscription->id);

                if ($position !== $expectedPosition) {
                    $this->input->validateFor($category, $input, $locked->mediaCaps($position));
                }
            }

            $ad = $this->ads->create([
                'user_id' => $user->id,
                'category_id' => $category->id,
                'area_id' => $clean['area_id'],
                'status' => AdStatus::Pending,
                'source' => $subscription === null ? 'free' : 'subscription',
                'subscription_id' => $subscription?->id,
                'subscription_position' => $position,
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
