<?php

namespace Modules\Reports\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Identity\Models\User;
use Modules\Reports\Database\Factories\ReportFactory;
use Modules\Reports\Enums\ReportOutcome;
use Modules\Reports\Enums\ReportStatus;

/**
 * A user's report of an ad (Epic 9 D17, D18). Reports never change the ad. The handling fields are set when an Admin handles it.
 *
 * @property int $id
 * @property int $ad_id
 * @property int $user_id
 * @property int $report_reason_id
 * @property string|null $note
 * @property ReportStatus $status
 * @property ReportOutcome|null $outcome
 * @property int|null $handled_by_admin_id
 * @property string|null $admin_note
 * @property Carbon|null $handled_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Ad $ad
 * @property-read User $user
 * @property-read ReportReason $reason
 * @property-read Admin|null $handledBy
 */
#[UseFactory(ReportFactory::class)]
class Report extends Model
{
    /** @use HasFactory<ReportFactory> */
    use HasFactory;

    protected $guarded = ['open_key'];

    protected function casts(): array
    {
        return [
            'status' => ReportStatus::class,
            'outcome' => ReportOutcome::class,
            'handled_at' => 'datetime',
        ];
    }

    /**
     * D19: a soft-deleted ad's reports stay in the queue.
     *
     * @return BelongsTo<Ad, $this>
     */
    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class)->withTrashed();
    }

    /**
     * The reporter.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<ReportReason, $this>
     */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(ReportReason::class, 'report_reason_id');
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'handled_by_admin_id');
    }
}
