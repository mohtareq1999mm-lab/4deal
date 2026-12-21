<?php

namespace Tests\Feature\Reviews;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ads\Models\Ad;
use Modules\Identity\Models\User;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Services\ReviewNumbersService;
use Tests\TestCase;

/**
 * TC-E9-01-08, 09: the ad page rating box and `GET /api/v1/ads/{ad}/reviews` (Epic 9 D12, D13).
 */
class PublicReviewsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Approved reviews counted as an approval leaves them (D9, D10).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function approvedReview(Ad $ad, array $attributes = []): Review
    {
        $review = Review::factory()->approved()->create(['ad_id' => $ad->id] + $attributes);
        app(ReviewNumbersService::class)->refresh([$ad->id], [$review->advertiser_id]);

        return $review;
    }

    public function test_t_c_e9_01_08_rating_box_shows_counts_and_null_stars_without_reviews(): void
    {
        $ad = Ad::factory()->live()->create();

        $this->getJson("/api/v1/ads/{$ad->id}")->assertOk()
            ->assertJsonPath('data.rating', ['ad_stars' => null, 'ad_review_count' => 0, 'advertiser_stars' => null, 'advertiser_review_count' => 0]);

        // Approved reviews without advertiser stars: the ad has stars, the advertiser rating row exists with count 0.
        $this->approvedReview($ad, ['ad_stars' => 5]);
        $this->approvedReview($ad, ['ad_stars' => 4]);
        Review::factory()->create(['ad_id' => $ad->id, 'ad_stars' => 1, 'advertiser_stars' => 1]);

        $this->getJson("/api/v1/ads/{$ad->id}")->assertOk()
            ->assertJsonPath('data.rating', ['ad_stars' => 4.5, 'ad_review_count' => 2, 'advertiser_stars' => null, 'advertiser_review_count' => 0]);

        // The advertiser rating counts approved reviews on any of their ads.
        $other = Ad::factory()->live()->create(['user_id' => $ad->user_id]);
        $this->approvedReview($other, ['ad_stars' => 3, 'advertiser_stars' => 4]);
        $this->approvedReview($ad, ['ad_stars' => 3, 'advertiser_stars' => 3]);

        // JSON drops the zero fraction: 4.0 arrives as 4.
        $this->getJson("/api/v1/ads/{$ad->id}")->assertOk()
            ->assertJsonPath('data.rating', ['ad_stars' => 4, 'ad_review_count' => 3, 'advertiser_stars' => 3.5, 'advertiser_review_count' => 2]);
    }

    public function test_t_c_e9_01_09_public_list_shows_approved_reviews_with_first_name_only(): void
    {
        $this->freezeTime();
        $ad = Ad::factory()->live()->create();
        Review::factory()->approved()->for(User::factory()->state(['name' => 'أحمد محمد علي']))->create([
            'ad_id' => $ad->id, 'ad_stars' => 5, 'advertiser_stars' => 4, 'comment' => 'بائع ممتاز', 'created_at' => now()->subDays(2),
        ]);
        Review::factory()->approved()->for(User::factory()->state(['name' => 'Sara Hassan']))->create(['ad_id' => $ad->id, 'ad_stars' => 3, 'created_at' => now()->subDay()]);
        Review::factory()->create(['ad_id' => $ad->id, 'comment' => 'قيد المراجعة']);
        Review::factory()->rejected()->create(['ad_id' => $ad->id, 'comment' => 'مرفوض']);
        Review::factory()->approved()->create(['comment' => 'إعلان آخر']);

        // No login; newest first; pending, rejected and other ads' reviews are left out.
        $this->getJson("/api/v1/ads/{$ad->id}/reviews?per_page=1")->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data', [['ad_stars' => 3, 'advertiser_stars' => null, 'comment' => null, 'reviewer_name' => 'Sara', 'created_at' => now()->subDay()->toIso8601String()]]);

        $this->getJson("/api/v1/ads/{$ad->id}/reviews?per_page=1&page=2")->assertOk()
            ->assertJsonPath('data', [['ad_stars' => 5, 'advertiser_stars' => 4, 'comment' => 'بائع ممتاز', 'reviewer_name' => 'أحمد', 'created_at' => now()->subDays(2)->toIso8601String()]]);

        // Same visibility as the ad page: an ad that is not public answers 404.
        $paused = Ad::factory()->paused()->create();
        Review::factory()->approved()->create(['ad_id' => $paused->id]);
        $this->getJson("/api/v1/ads/{$paused->id}/reviews")->assertStatus(404)->assertJsonPath('code', 'http.not_found');
        $this->getJson('/api/v1/ads/999999/reviews')->assertStatus(404)->assertJsonPath('code', 'http.not_found');
    }

    public function test_public_list_validates_per_page_like_the_other_lists(): void
    {
        $ad = Ad::factory()->live()->create();

        foreach (['per_page=0', 'per_page=101', 'per_page=abc', 'page=0'] as $query) {
            $this->getJson("/api/v1/ads/{$ad->id}/reviews?$query")
                ->assertUnprocessable()
                ->assertJsonPath('code', 'validation.failed');
        }

        $this->getJson("/api/v1/ads/{$ad->id}/reviews?per_page=100&page=1")->assertOk()->assertJsonPath('meta.per_page', 100);
    }
}
