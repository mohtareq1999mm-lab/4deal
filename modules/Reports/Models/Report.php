<?php

namespace Modules\Reports\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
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
 * @property string|null $outcome
 * @property int|null $handled_by_admin_id
 * @property string|null $admin_note
 * @property Carbon|null $handled_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Report extends Model
{
    protected $guarded = ['open_key'];

    protected function casts(): array
    {
        return [
            'status' => ReportStatus::class,
            'handled_at' => 'datetime',
        ];
    }
}
