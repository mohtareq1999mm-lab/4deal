<?php

namespace Tests\Integration\Reviews;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Identity\Models\User;
use Modules\Reviews\Models\AdvertiserRating;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Services\ReviewModerationService;
use Modules\Reviews\Services\ReviewService;
use Tests\TestCase;

/**
 * TC-E9-03-01 to 04, 07 and 08: the stored ad numbers (D9) and advertiser ratings (D10), recomputed in full on every
 * approve, reject and edit, and the purge clean-up (D11). TC-E9-03-06 (reindex) is in ReviewReindexTest.
 */
class ReviewNumbersTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'احذف رقم الهاتف من التعليق';

    private function moderation(): ReviewModerationService
    {
        return app(ReviewModerationService::class);
    }

    private function admin(): Admin
    {
        return Admin::factory()->create();
    }

    /**
     * @return array{review_count: int, good_review_count: int, rating_average: float}
     */
    private function numbers(Ad $ad): array
    {
        $ad = Ad::withTrashed()->findOrFail($ad->id);

        return ['review_count' => (int) $ad->review_count, 'good_review_count' => (int) $ad->good_review_count, 'rating_average' => (float) $ad->rating_average];
    }

    /**
     * @return array{average: float, count: int}|null
     */
    private function advertiserRating(User|int $advertiser): ?array
    {
        $rating = AdvertiserRating::query()->find($advertiser instanceof User ? $advertiser->id : $advertiser);

        return $rating === null ? null : ['average' => (float) $rating->average, 'count' => $rating->count];
    }

    public function test_t_c_e9_03_01_counts_after_approve_reject_and_edit(): void
    {
        $ad = Ad::factory()->live()->create();
        $five = Review::factory()->create(['ad_id' => $ad->id, 'ad_stars' => 5, 'advertiser_stars' => 4]);
        $two = Review::factory()->create(['ad_id' => $ad->id, 'ad_stars' => 2]);
        $four = Review::factory()->create(['ad_id' => $ad->id, 'ad_stars' => 4]);

        $this->moderation()->approve($this->admin(), $five->id);
        $this->assertSame(['review_count' => 1, 'good_review_count' => 1, 'rating_average' => 5.0], $this->numbers($ad));
        $this->assertSame(['average' => 4.0, 'count' => 1], $this->advertiserRating($ad->user_id));

        $this->moderation()->approve($this->admin(), $two->id);
        $this->assertSame(['review_count' => 2, 'good_review_count' => 1, 'rating_average' => 3.5], $this->numbers($ad));

        $this->moderation()->reject($this->admin(), $four->id, self::REASON);
        $this->assertSame(['review_count' => 2, 'good_review_count' => 1, 'rating_average' => 3.5], $this->numbers($ad));

        app(ReviewService::class)->update($five->user_id, $ad->id, ['ad_stars' => 1]);
        $this->assertSame(['review_count' => 1, 'good_review_count' => 0, 'rating_average' => 2.0], $this->numbers($ad));
        $this->assertSame(['average' => 0.0, 'count' => 0], $this->advertiserRating($ad->user_id));

        app(ReviewService::class)->update($four->user_id, $ad->id, ['ad_stars' => 4]);
        $this->moderation()->bulkApprove($this->admin(), [$five->id, $four->id]);
        $this->assertSame(['review_count' => 3, 'good_review_count' => 1, 'rating_average' => 2.33], $this->numbers($ad));
    }

    public function test_t_c_e9_03_02_good_review_count_counts_only_4_and_5_stars(): void
    {
        $ad = Ad::factory()->live()->create();
        $ids = [];

        foreach ([1, 2, 3, 4, 5, 5] as $stars) {
            $ids[] = Review::factory()->create(['ad_id' => $ad->id, 'ad_stars' => $stars])->id;
        }

        $this->moderation()->bulkApprove($this->admin(), $ids);

        $this->assertSame(['review_count' => 6, 'good_review_count' => 3, 'rating_average' => 3.33], $this->numbers($ad));
    }

    public function test_t_c_e9_03_03_advertiser_rating_averages_advertiser_stars_across_their_ads(): void
    {
        $advertiser = User::factory()->create();
        $first = Ad::factory()->live()->create(['user_id' => $advertiser->id]);
        $second = Ad::factory()->expired()->create(['user_id' => $advertiser->id]);
        $other = Ad::factory()->live()->create();
        $ids = [
            Review::factory()->create(['ad_id' => $first->id, 'advertiser_stars' => 5])->id,
            Review::factory()->create(['ad_id' => $first->id, 'advertiser_stars' => 4])->id,
            Review::factory()->create(['ad_id' => $second->id, 'advertiser_stars' => 2])->id,
            Review::factory()->create(['ad_id' => $other->id, 'advertiser_stars' => 1])->id,
        ];
        $pending = Review::factory()->create(['ad_id' => $second->id, 'advertiser_stars' => 1]);

        $this->moderation()->bulkApprove($this->admin(), $ids);

        $this->assertSame(['average' => 3.67, 'count' => 3], $this->advertiserRating($advertiser));
        $this->assertSame(['average' => 1.0, 'count' => 1], $this->advertiserRating($other->user_id));

        $this->moderation()->reject($this->admin(), $pending->id, self::REASON);
        $this->assertSame(['average' => 3.67, 'count' => 3], $this->advertiserRating($advertiser));
    }

    public function test_t_c_e9_03_04_reviews_without_advertiser_stars_do_not_count_for_the_advertiser(): void
    {
        $ad = Ad::factory()->live()->create();
        $ids = [
            Review::factory()->create(['ad_id' => $ad->id, 'ad_stars' => 1, 'advertiser_stars' => null])->id,
            Review::factory()->create(['ad_id' => $ad->id, 'ad_stars' => 5, 'advertiser_stars' => 3])->id,
        ];

        $this->moderation()->bulkApprove($this->admin(), $ids);

        $this->assertSame(['average' => 3.0, 'count' => 1], $this->advertiserRating($ad->user_id));
        $this->assertSame(2, $this->numbers($ad)['review_count']);
    }

    public function test_t_c_e9_03_07_purge_clears_ad_stars_and_text_and_keeps_advertiser_stars(): void
    {
        Storage::fake('media');
        $advertiser = User::factory()->create();
        $gone = Ad::factory()->live()->create(['user_id' => $advertiser->id]);
        $kept = Ad::factory()->live()->create(['user_id' => $advertiser->id]);
        $approved = Review::factory()->create(['ad_id' => $gone->id, 'ad_stars' => 5, 'advertiser_stars' => 4, 'comment' => 'بائع ممتاز']);
        $rejected = Review::factory()->rejected()->create(['ad_id' => $gone->id, 'ad_stars' => 1, 'advertiser_stars' => 1, 'comment' => 'رقم الهاتف 0790000000']);
        $onKept = Review::factory()->create(['ad_id' => $kept->id, 'ad_stars' => 3, 'advertiser_stars' => 2, 'comment' => 'جيد']);
        $this->moderation()->bulkApprove($this->admin(), [$approved->id, $onKept->id]);
        $this->assertSame(['average' => 3.0, 'count' => 2], $this->advertiserRating($advertiser));
        $gone->forceFill(['deleted_at' => now()->subMonths(2)])->save();

        $this->artisan('ads:purge')->assertSuccessful();

        foreach ([[$approved, 4], [$rejected, 1]] as [$review, $advertiserStars]) {
            $review->refresh();
            $this->assertNull($review->ad_id);
            $this->assertNull($review->ad_stars);
            $this->assertNull($review->comment);
            $this->assertSame($advertiser->id, $review->advertiser_id);
            $this->assertSame($advertiserStars, $review->advertiser_stars);
        }

        $this->assertSame('جيد', $onKept->refresh()->comment);
        $this->assertSame(3, $onKept->ad_stars);
        $this->assertSame(['average' => 3.0, 'count' => 2], $this->advertiserRating($advertiser));

        // A later recompute still counts the purged review's advertiser stars.
        $this->moderation()->approve($this->admin(), Review::factory()->create(['ad_id' => $kept->id, 'advertiser_stars' => 3])->id);
        $this->assertSame(['average' => 3.0, 'count' => 3], $this->advertiserRating($advertiser));
        $this->assertSame(['review_count' => 2, 'good_review_count' => 1, 'rating_average' => 3.5], $this->numbers($kept));
    }

    public function test_t_c_e9_03_08_approved_reviews_on_suspended_ads_still_count_for_the_advertiser(): void
    {
        $advertiser = User::factory()->create();
        $live = Ad::factory()->live()->create(['user_id' => $advertiser->id]);
        $paused = Ad::factory()->paused()->create(['user_id' => $advertiser->id]);
        $review = Review::factory()->create(['ad_id' => $live->id, 'advertiser_stars' => 5]);
        $onPaused = Review::factory()->create(['ad_id' => $paused->id, 'advertiser_stars' => 2]);
        $this->moderation()->bulkApprove($this->admin(), [$review->id, $onPaused->id]);

        Ad::query()->whereKey($live->id)->update(['status' => AdStatus::Suspended->value]);
        $pending = Review::factory()->create(['ad_id' => $live->id, 'advertiser_stars' => 2]);
        $this->moderation()->approve($this->admin(), $pending->id);

        $this->assertSame(['average' => 3.0, 'count' => 3], $this->advertiserRating($advertiser));
        $this->assertSame(['review_count' => 2, 'good_review_count' => 2, 'rating_average' => 4.0], $this->numbers($live));
    }
}
