<?php

namespace Modules\Reviews\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Ads\Models\Ad;
use Modules\Identity\Models\User;
use Modules\Reviews\Enums\ReviewStatus;
use Modules\Reviews\Models\Review;

/**
 * A pending review of a live ad by a new user; the advertiser is the ad's owner.
 *
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    protected $model = Review::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ad_id' => fn (): int => Ad::factory()->live()->create()->id,
            'user_id' => User::factory(),
            'advertiser_id' => fn (array $attributes): int => Ad::withTrashed()->findOrFail($attributes['ad_id'])->user_id,
            'ad_stars' => 4,
            'advertiser_stars' => null,
            'comment' => null,
            'status' => ReviewStatus::Pending,
        ];
    }

    public function approved(): static
    {
        return $this->state(['status' => ReviewStatus::Approved]);
    }

    public function rejected(): static
    {
        return $this->state(['status' => ReviewStatus::Rejected, 'rejection_reason' => 'احذف رقم الهاتف من التعليق']);
    }
}
