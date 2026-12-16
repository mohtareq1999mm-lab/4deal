<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Admin\Models\Admin;
use Modules\Ads\Events\AdMoved;
use Modules\Ads\Jobs\MoveAdBatch;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdMoveBatch;
use Modules\Ads\Notifications\AdMovedNotification;
use Modules\Ads\Notifications\AdMoveSummaryNotification;
use Modules\Ads\Repositories\AdMoveRepository;
use Modules\Ads\Repositories\AdRepository;
use Modules\Audit\Actions\AuditLogger;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryPostingRules;

/**
 * What the Admin does to move ads (E3-07, D28 to D30): one ad at once, or a batch in a queued job. A move only
 * changes `category_id`: status, dates, values, gallery and the open revision stay as they are. Every move is audited
 * in its transaction; the owner mail and `AdMoved` run after commit.
 */
class AdMoveService
{
    public function __construct(
        private AdRepository $ads,
        private AdMoveRepository $moves,
        private CategoryPostingRules $posting,
        private AuditLogger $audit,
    ) {}

    /**
     * @throws ApiException 404 unknown ad; 422 `catalog.category_not_postable` when the target takes no new ads
     */
    public function move(Admin $actor, int $adId, int $categoryId): Ad
    {
        $ad = $this->apply($actor, $adId, $categoryId);

        if ($ad !== null) {
            $ad->user->notify(new AdMovedNotification($ad->id, $ad->title, $this->categoryNames($ad->category)));
        }

        return $this->ads->findForAdmin($adId) ?? throw new ApiException(ErrorCode::NotFound);
    }

    /**
     * Checks the target once and queues the batch; the job checks it again for each ad.
     *
     * @param  list<int>|null  $adIds  A selection; null when `$sourceCategoryId` is given.
     *
     * @throws ApiException 422 `catalog.category_not_postable`
     */
    public function startBatch(Admin $actor, int $targetCategoryId, ?array $adIds, ?int $sourceCategoryId): AdMoveBatch
    {
        $batch = DB::transaction(function () use ($actor, $targetCategoryId, $adIds, $sourceCategoryId): AdMoveBatch {
            $this->posting->assertCanReceiveNewAd($targetCategoryId);

            return $this->moves->createBatch([
                'admin_id' => $actor->id,
                'target_category_id' => $targetCategoryId,
                'source_category_id' => $sourceCategoryId,
                'ad_ids' => $adIds === null ? null : array_values(array_unique($adIds)),
                'status' => 'queued',
            ]);
        });

        MoveAdBatch::dispatch($batch->id);

        return $batch->load('targetCategory');
    }

    /**
     * @throws ApiException 404 unknown batch
     */
    public function batch(int $batchId): AdMoveBatch
    {
        return $this->moves->findBatch($batchId) ?? throw new ApiException(ErrorCode::NotFound);
    }

    /**
     * Moves every ad of the batch, each in its own transaction, then mails each owner once. A failed ad is listed on
     * the batch with its error code and does not stop the others.
     */
    public function runBatch(int $batchId): void
    {
        $batch = $this->moves->claimQueued($batchId);

        if ($batch === null) {
            return;
        }

        $actor = $this->moves->admin($batch->admin_id);
        $adIds = $batch->ad_ids ?? $this->moves->adIdsInCategory((int) $batch->source_category_id);
        $moved = 0;
        $failures = [];
        $owners = [];

        foreach ($adIds as $adId) {
            try {
                $ad = $this->apply($actor, $adId, $batch->target_category_id);
            } catch (ApiException $exception) {
                $failures[] = ['ad_id' => $adId, 'code' => $exception->errorCode->value];

                continue;
            } catch (ValidationException) {
                $failures[] = ['ad_id' => $adId, 'code' => ErrorCode::ValidationFailed->value];

                continue;
            }

            if ($ad !== null) {
                $moved++;
                $owners[$ad->user_id] = ['ad' => $ad, 'count' => ($owners[$ad->user_id]['count'] ?? 0) + 1];
            }
        }

        $this->moves->updateBatch($batch, ['status' => 'done', 'total' => count($adIds), 'moved' => $moved, 'failures' => $failures, 'finished_at' => now()]);

        foreach ($owners as ['ad' => $ad, 'count' => $count]) {
            $ad->user->notify(new AdMoveSummaryNotification($count, $this->categoryNames($ad->category)));
        }
    }

    public function markBatchFailed(int $batchId): void
    {
        $batch = $this->moves->findBatch($batchId);

        if ($batch !== null && $batch->status !== 'done') {
            $this->moves->updateBatch($batch, ['status' => 'failed', 'finished_at' => now()]);
        }
    }

    /**
     * One move in its own transaction. Returns the moved ad, or null when it already sat in the target category.
     *
     * @throws ApiException
     * @throws ValidationException
     */
    private function apply(Admin $actor, int $adId, int $categoryId): ?Ad
    {
        return DB::transaction(function () use ($actor, $adId, $categoryId): ?Ad {
            $ad = $this->ads->findForUpdate($adId) ?? throw new ApiException(ErrorCode::NotFound);
            $this->posting->assertCanReceiveNewAd($categoryId);

            if ($ad->category_id === $categoryId) {
                return null;
            }

            $oldCategoryId = $ad->category_id;
            $this->ads->update($ad, ['category_id' => $categoryId]);
            $ad->unsetRelation('category');
            $this->audit->log('ad.moved', $ad, ['category' => $oldCategoryId], ['category' => $categoryId], actor: $actor);
            AdMoved::dispatch($ad->id, $oldCategoryId, $categoryId);

            return $ad;
        });
    }

    /**
     * @return array<string, string> Name by locale, with the Arabic name where a locale has none.
     */
    private function categoryNames(Category $category): array
    {
        $ar = (string) $category->getTranslation('name', 'ar');

        return ['ar' => $ar, 'en' => (string) $category->getTranslation('name', 'en') ?: $ar];
    }
}
