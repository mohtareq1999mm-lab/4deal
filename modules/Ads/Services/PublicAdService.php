<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\Ads\Enums\ContactEventType;
use Modules\Ads\Models\Ad;
use Modules\Ads\Repositories\PublicAdRepository;
use Modules\Ads\Support\AdStanding;
use Modules\Identity\Models\User;

/**
 * What visitors and signed-in users do with a public ad (E3-09, E3-10): read it, reveal its numbers, record presses.
 */
class PublicAdService
{
    public const RELATED_CACHE_KEY = 'ads.related';

    public const RELATED_CACHE_SECONDS = 600;

    public const RELATED_PICK = 7;

    public const RELATED_SHOWN = 6;

    public function __construct(private PublicAdRepository $ads) {}

    /**
     * @throws ApiException
     */
    public function find(int $adId): Ad
    {
        return $this->ads->findPublic($adId) ?? throw new ApiException(ErrorCode::NotFound);
    }

    /**
     * Related ads (Epic 8 D11): every 10 minutes each leaf category picks 7 eligible ads at random (the same pick for every
     * viewer); the viewed ad is dropped and up to 6 are shown. No parent fallback, no free filler.
     *
     * @return Collection<int, Ad>
     */
    public function related(Ad $viewed): Collection
    {
        $ids = Cache::store('failover')->remember(
            self::RELATED_CACHE_KEY.'.'.$viewed->category_id,
            self::RELATED_CACHE_SECONDS,
            fn (): array => collect($this->ads->relatedCandidateIds($viewed->category_id))->shuffle()->take(self::RELATED_PICK)->values()->all(),
        );

        return $this->ads->relatedCards(array_slice(array_values(array_diff($ids, [$viewed->id])), 0, self::RELATED_SHOWN));
    }

    /**
     * The shown numbers only (D34); a hidden number is never returned. Records a `reveal` event.
     *
     * @return array{phone: string|null, whatsapp: string|null}
     *
     * @throws ApiException
     */
    public function reveal(User $user, int $adId): array
    {
        $ad = $this->find($adId);
        $this->ads->recordContactEvent($ad, $user->id, ContactEventType::Reveal);

        return [
            'phone' => $ad->show_phone ? $ad->phone : null,
            'whatsapp' => $ad->show_whatsapp ? $ad->whatsapp : null,
        ];
    }

    /**
     * The ad's facts as seen by the user, in any status, deleted included (Epic 9 D2, D3 apply their rules to it): the
     * owner, the status, whether it is deleted and whether the user pressed "show number" on it, at any time.
     *
     * @throws ApiException 404 when there is no such ad.
     */
    public function standingFor(int $adId, int $userId): AdStanding
    {
        $ad = $this->ads->findWithTrashed($adId) ?? throw new ApiException(ErrorCode::NotFound);

        return new AdStanding($ad->user_id, $ad->status, $ad->trashed(), $this->ads->hasContactEvent($adId, $userId, ContactEventType::Reveal));
    }

    /**
     * @throws ApiException
     */
    public function recordPress(User $user, int $adId, ContactEventType $type): void
    {
        $this->ads->recordContactEvent($this->find($adId), $user->id, $type);
    }
}
