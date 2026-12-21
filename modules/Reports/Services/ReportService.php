<?php

namespace Modules\Reports\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Ads\Services\PublicAdService;
use Modules\Reports\Enums\ReportStatus;
use Modules\Reports\Models\Report;
use Modules\Reports\Repositories\ReportRepository;

/**
 * A user reports an ad (Epic 9 D17). A report never changes the ad, however many there are.
 */
class ReportService
{
    public function __construct(private ReportRepository $reports, private PublicAdService $ads) {}

    /**
     * The reason was checked active by the request.
     *
     * @param  array{reason_id: int, note?: string|null}  $values
     *
     * @throws ApiException
     */
    public function create(int $userId, int $adId, array $values): Report
    {
        if ($this->ads->find($adId)->user_id === $userId) {
            throw new ApiException(ErrorCode::ReportsOwnAd);
        }

        try {
            return $this->reports->create([
                'ad_id' => $adId,
                'user_id' => $userId,
                'report_reason_id' => $values['reason_id'],
                'note' => $values['note'] ?? null,
                'status' => ReportStatus::Open,
            ]);
        } catch (UniqueConstraintViolationException) {
            // The unique (ad_id, user_id, open_key) key allows one open report per user per ad, also for two requests at once.
            throw new ApiException(ErrorCode::ReportsAlreadyOpen);
        }
    }
}
