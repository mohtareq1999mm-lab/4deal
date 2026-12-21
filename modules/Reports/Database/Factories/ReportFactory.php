<?php

namespace Modules\Reports\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Ads\Models\Ad;
use Modules\Identity\Models\User;
use Modules\Reports\Enums\ReportStatus;
use Modules\Reports\Models\Report;
use Modules\Reports\Models\ReportReason;

/**
 * An open report of a live ad by a new user.
 *
 * @extends Factory<Report>
 */
class ReportFactory extends Factory
{
    protected $model = Report::class;

    public function definition(): array
    {
        return [
            'ad_id' => Ad::factory()->live(),
            'user_id' => User::factory(),
            'report_reason_id' => ReportReason::factory(),
            'note' => 'السعر غير حقيقي',
            'status' => ReportStatus::Open,
        ];
    }
}
