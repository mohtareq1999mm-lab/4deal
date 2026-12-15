<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Modules\Ads\Models\Ad;
use Modules\Ads\Repositories\PublicAdRepository;
use Modules\Identity\Models\User;

/**
 * What visitors and signed-in users do with a public ad (E3-09, E3-10): read it, reveal its numbers, record presses.
 */
class PublicAdService
{
    public const EVENT_TYPES = ['whatsapp', 'call'];

    public function __construct(private PublicAdRepository $ads) {}

    /**
     * @throws ApiException
     */
    public function find(int $adId): Ad
    {
        return $this->ads->findPublic($adId) ?? throw new ApiException(ErrorCode::NotFound);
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
        $this->ads->recordContactEvent($ad, $user->id, 'reveal');

        return [
            'phone' => $ad->show_phone ? $ad->phone : null,
            'whatsapp' => $ad->show_whatsapp ? $ad->whatsapp : null,
        ];
    }

    /**
     * @param  'whatsapp'|'call'  $type
     *
     * @throws ApiException
     */
    public function recordPress(User $user, int $adId, string $type): void
    {
        $this->ads->recordContactEvent($this->find($adId), $user->id, $type);
    }
}
