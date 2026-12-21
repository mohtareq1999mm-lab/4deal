<?php

namespace Tests\Feature\Reviews;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdContactEvent;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * TC-E9-01-01 to 07, 10, 11: `POST /api/v1/ads/{ad}/reviews`, `GET` and `PUT /api/v1/ads/{ad}/my-review` (Epic 9 D2 to D5, D14).
 */
class WriteReviewTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(?User $user = null): User
    {
        $user ??= User::factory()->create(['status' => UserStatus::Active]);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken(JWTAuth::fromUser($user));

        return $user;
    }

    private function reveal(Ad $ad, User $user): void
    {
        AdContactEvent::query()->create(['ad_id' => $ad->id, 'user_id' => $user->id, 'type' => 'reveal']);
    }

    public function test_t_c_e9_01_01_user_who_never_revealed_the_number_cannot_review(): void
    {
        $ad = Ad::factory()->live()->create();
        $user = $this->signIn();
        AdContactEvent::query()->create(['ad_id' => $ad->id, 'user_id' => $user->id, 'type' => 'call']);

        $this->postJson("/api/v1/ads/{$ad->id}/reviews", ['ad_stars' => 5])
            ->assertStatus(403)
            ->assertJsonPath('code', 'reviews.not_eligible');

        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_t_c_e9_01_02_user_with_a_reveal_can_review(): void
    {
        $ad = Ad::factory()->live()->create();
        $user = $this->signIn();
        $this->reveal($ad, $user);

        $this->postJson("/api/v1/ads/{$ad->id}/reviews", ['ad_stars' => 4, 'advertiser_stars' => 5, 'comment' => 'بائع ممتاز'])
            ->assertStatus(201)
            ->assertJsonPath('data.ad_id', $ad->id)
            ->assertJsonPath('data.ad_stars', 4)
            ->assertJsonPath('data.advertiser_stars', 5)
            ->assertJsonPath('data.comment', 'بائع ممتاز');

        $this->assertDatabaseHas('reviews', ['ad_id' => $ad->id, 'user_id' => $user->id, 'advertiser_id' => $ad->user_id, 'ad_stars' => 4, 'advertiser_stars' => 5]);
    }

    public function test_t_c_e9_01_03_owner_cannot_review_their_own_ad(): void
    {
        $ad = Ad::factory()->live()->create();
        $owner = $this->signIn($ad->user()->firstOrFail());
        $this->reveal($ad, $owner);

        $this->postJson("/api/v1/ads/{$ad->id}/reviews", ['ad_stars' => 5])
            ->assertStatus(403)
            ->assertJsonPath('code', 'reviews.own_ad');

        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_t_c_e9_01_04_ad_stars_required_advertiser_stars_and_comment_optional_and_bounded(): void
    {
        $ad = Ad::factory()->live()->create();
        $user = $this->signIn();
        $this->reveal($ad, $user);
        $url = "/api/v1/ads/{$ad->id}/reviews";

        foreach ([
            [[], 'ad_stars'],
            [['ad_stars' => 0], 'ad_stars'],
            [['ad_stars' => 6], 'ad_stars'],
            [['ad_stars' => 'five'], 'ad_stars'],
            [['ad_stars' => 3, 'advertiser_stars' => 0], 'advertiser_stars'],
            [['ad_stars' => 3, 'advertiser_stars' => 6], 'advertiser_stars'],
            [['ad_stars' => 3, 'comment' => str_repeat('a', 1001)], 'comment'],
        ] as [$body, $field]) {
            $this->postJson($url, $body)->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors($field);
        }

        $this->assertDatabaseCount('reviews', 0);

        $this->postJson($url, ['ad_stars' => 1, 'comment' => str_repeat('a', 1000)])
            ->assertStatus(201)
            ->assertJsonPath('data.advertiser_stars', null);

        $this->putJson("/api/v1/ads/{$ad->id}/my-review", ['ad_stars' => 6])->assertStatus(422)->assertJsonValidationErrors('ad_stars');

        $this->putJson("/api/v1/ads/{$ad->id}/my-review", ['ad_stars' => 5])
            ->assertOk()
            ->assertJsonPath('data.ad_stars', 5)
            ->assertJsonPath('data.comment', null);
    }

    public function test_t_c_e9_01_05_second_review_is_refused(): void
    {
        $ad = Ad::factory()->live()->create();
        $user = $this->signIn();
        $this->reveal($ad, $user);

        $this->postJson("/api/v1/ads/{$ad->id}/reviews", ['ad_stars' => 5])->assertStatus(201);
        $this->postJson("/api/v1/ads/{$ad->id}/reviews", ['ad_stars' => 1])
            ->assertStatus(409)
            ->assertJsonPath('code', 'reviews.already_exists');

        $this->assertDatabaseCount('reviews', 1);
        $this->assertDatabaseHas('reviews', ['ad_id' => $ad->id, 'user_id' => $user->id, 'ad_stars' => 5]);

        $other = Ad::factory()->live()->create();
        $this->reveal($other, $user);
        $this->postJson("/api/v1/ads/{$other->id}/reviews", ['ad_stars' => 3])->assertStatus(201);
    }

    public function test_t_c_e9_01_06_expired_and_paused_ads_accept_suspended_and_deleted_refuse(): void
    {
        $user = $this->signIn();

        foreach (['expired', 'paused'] as $state) {
            $ad = Ad::factory()->{$state}()->create();
            $this->reveal($ad, $user);
            $this->postJson("/api/v1/ads/{$ad->id}/reviews", ['ad_stars' => 4])->assertStatus(201);
        }

        $suspended = Ad::factory()->suspended()->create();
        $deleted = Ad::factory()->live()->create();
        $this->reveal($suspended, $user);
        $this->reveal($deleted, $user);
        $deleted->delete();

        foreach ([$suspended, $deleted] as $ad) {
            $this->postJson("/api/v1/ads/{$ad->id}/reviews", ['ad_stars' => 4])
                ->assertStatus(409)
                ->assertJsonPath('code', 'ads.invalid_state');
        }

        $this->postJson('/api/v1/ads/999999/reviews', ['ad_stars' => 4])->assertStatus(404)->assertJsonPath('code', 'http.not_found');
        $this->assertDatabaseCount('reviews', 2);
    }

    public function test_t_c_e9_01_07_new_review_is_pending_and_not_shown(): void
    {
        $ad = Ad::factory()->live()->create();
        $user = $this->signIn();
        $this->reveal($ad, $user);

        $this->postJson("/api/v1/ads/{$ad->id}/reviews", ['ad_stars' => 5])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.rejection_reason', null);

        $this->assertDatabaseHas('reviews', ['ad_id' => $ad->id, 'user_id' => $user->id, 'status' => 'pending']);

        $this->getJson("/api/v1/ads/{$ad->id}/reviews")->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.total', 0);
        $this->getJson("/api/v1/ads/{$ad->id}")->assertOk()->assertJsonPath('data.rating.ad_review_count', 0);
    }

    public function test_t_c_e9_01_10_my_review_shows_status_and_reason_and_404_when_none(): void
    {
        $ad = Ad::factory()->live()->create();
        $user = $this->signIn();
        $url = "/api/v1/ads/{$ad->id}/my-review";

        $this->getJson($url)->assertStatus(404)->assertJsonPath('code', 'http.not_found');
        $this->putJson($url, ['ad_stars' => 4])->assertStatus(404)->assertJsonPath('code', 'http.not_found');

        $this->reveal($ad, $user);
        $this->postJson("/api/v1/ads/{$ad->id}/reviews", ['ad_stars' => 2, 'comment' => 'سيئ'])->assertStatus(201);
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.ad_stars', 2);

        // The Admin rejection is E9-02 (#128); set the row as the moderation will leave it.
        DB::table('reviews')->update(['status' => 'rejected', 'rejection_reason' => 'احذف رقم الهاتف من التعليق']);

        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'احذف رقم الهاتف من التعليق')
            ->assertJsonPath('data.comment', 'سيئ');

        // Editing a rejected review resubmits it; editing an approved one sends it back to pending (D5).
        $this->putJson($url, ['ad_stars' => 3, 'comment' => 'مقبول'])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.rejection_reason', null)
            ->assertJsonPath('data.comment', 'مقبول');

        DB::table('reviews')->update(['status' => 'approved']);
        $this->putJson($url, ['ad_stars' => 4])->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertDatabaseCount('reviews', 1);

        $this->signIn();
        $this->getJson($url)->assertStatus(404);
    }

    public function test_t_c_e9_01_11_reviewer_has_no_delete(): void
    {
        $ad = Ad::factory()->live()->create();
        $user = $this->signIn();
        $this->reveal($ad, $user);
        $this->postJson("/api/v1/ads/{$ad->id}/reviews", ['ad_stars' => 5])->assertStatus(201);

        $this->deleteJson("/api/v1/ads/{$ad->id}/my-review")->assertStatus(405);
        $this->deleteJson("/api/v1/ads/{$ad->id}/reviews")->assertStatus(405);

        $this->assertDatabaseCount('reviews', 1);
    }
}
