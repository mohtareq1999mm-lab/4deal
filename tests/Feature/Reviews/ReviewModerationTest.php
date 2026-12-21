<?php

namespace Tests\Feature\Reviews;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdContactEvent;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Reviews\Models\AdvertiserRating;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Notifications\ReviewRejectedNotification;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E9-02-01 to 12: the Admin review queue, approve, reject and the bulk actions (Epic 9 D5 to D9, D15, D20).
 */
class ReviewModerationTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'احذف رقم الهاتف من التعليق';

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWith(array $permissions): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions($permissions);
        $admin = Admin::factory()->create()->assignRole($role);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    private function moderator(): static
    {
        return $this->actingAsAdminWith(['reviews.moderate']);
    }

    private function actingAsUser(User $user): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($user));
    }

    /**
     * A user who revealed the number writes a review through the API, as the reviewer would.
     *
     * @param  array<string, mixed>  $body
     */
    private function writeReview(Ad $ad, array $body): Review
    {
        $user = User::factory()->create(['status' => UserStatus::Active]);
        AdContactEvent::query()->create(['ad_id' => $ad->id, 'user_id' => $user->id, 'type' => 'reveal']);
        $this->actingAsUser($user)->postJson("/api/v1/ads/{$ad->id}/reviews", $body)->assertCreated();

        return Review::query()->where('user_id', $user->id)->sole();
    }

    private function reviewer(Review $review): User
    {
        return User::query()->findOrFail($review->user_id);
    }

    /**
     * @return array{review_count: int, good_review_count: int, rating_average: float}
     */
    private function numbers(Ad $ad): array
    {
        $ad = Ad::withTrashed()->findOrFail($ad->id);

        return ['review_count' => (int) $ad->review_count, 'good_review_count' => (int) $ad->good_review_count, 'rating_average' => (float) $ad->rating_average];
    }

    public function test_t_c_e9_02_01_pending_reviews_do_not_show_or_count(): void
    {
        $ad = Ad::factory()->live()->create();
        $review = $this->writeReview($ad, ['ad_stars' => 5, 'comment' => 'ممتاز']);

        // Pending shows only to its author, not in the public list, and counts nowhere.
        $this->actingAsUser($this->reviewer($review))->getJson("/api/v1/ads/{$ad->id}/my-review")->assertOk()->assertJsonPath('data.status', 'pending');
        $this->getJson("/api/v1/ads/{$ad->id}/reviews")->assertOk()->assertJsonPath('meta.total', 0);
        $this->assertSame(['review_count' => 0, 'good_review_count' => 0, 'rating_average' => 0.0], $this->numbers($ad));

        $this->moderator()->postJson("/api/v1/admin/reviews/{$review->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.id', $review->id)
            ->assertJsonPath('data.status', 'approved');

        $this->assertSame(['review_count' => 1, 'good_review_count' => 1, 'rating_average' => 5.0], $this->numbers($ad));
        $this->getJson("/api/v1/ads/{$ad->id}/reviews")->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.comment', 'ممتاز');
    }

    public function test_t_c_e9_02_02_an_edit_removes_it_from_the_counts_until_approved(): void
    {
        $ad = Ad::factory()->live()->create();
        $review = $this->writeReview($ad, ['ad_stars' => 4]);
        $this->moderator()->postJson("/api/v1/admin/reviews/{$review->id}/approve")->assertOk();
        $this->assertSame(['review_count' => 1, 'good_review_count' => 1, 'rating_average' => 4.0], $this->numbers($ad));

        $this->actingAsUser($this->reviewer($review))->putJson("/api/v1/ads/{$ad->id}/my-review", ['ad_stars' => 2])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');
        $this->assertSame(['review_count' => 0, 'good_review_count' => 0, 'rating_average' => 0.0], $this->numbers($ad));

        $this->moderator()->postJson("/api/v1/admin/reviews/{$review->id}/approve")->assertOk();
        $this->assertSame(['review_count' => 1, 'good_review_count' => 0, 'rating_average' => 2.0], $this->numbers($ad));
    }

    public function test_t_c_e9_02_03_editing_a_rejected_review_resubmits_it(): void
    {
        $ad = Ad::factory()->live()->create();
        $review = $this->writeReview($ad, ['ad_stars' => 1, 'comment' => 'اتصل بي 01000000000']);
        $this->moderator()->postJson("/api/v1/admin/reviews/{$review->id}/reject", ['reason' => self::REASON])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', self::REASON);

        $url = "/api/v1/ads/{$ad->id}/my-review";
        $this->actingAsUser($this->reviewer($review))->getJson($url)->assertJsonPath('data.rejection_reason', self::REASON);
        $this->actingAsUser($this->reviewer($review))->putJson($url, ['ad_stars' => 1, 'comment' => 'سيئ'])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.rejection_reason', null);

        $this->moderator()->getJson('/api/v1/admin/reviews?status=pending')->assertOk()->assertJsonPath('data.0.id', $review->id);
        $this->moderator()->postJson("/api/v1/admin/reviews/{$review->id}/approve")->assertOk();
        $this->assertSame(1, $this->numbers($ad)['review_count']);
    }

    public function test_t_c_e9_02_04_editing_a_pending_review_updates_it_in_place(): void
    {
        $ad = Ad::factory()->live()->create();
        $review = $this->writeReview($ad, ['ad_stars' => 3]);

        $this->actingAsUser($this->reviewer($review))->putJson("/api/v1/ads/{$ad->id}/my-review", ['ad_stars' => 5, 'comment' => 'تحسن'])->assertOk();

        $queue = $this->moderator()->getJson('/api/v1/admin/reviews?status=pending')->assertOk();
        $this->assertSame([$review->id], array_column($queue->json('data'), 'id'));
        $queue->assertJsonPath('data.0.ad_stars', 5)->assertJsonPath('data.0.comment', 'تحسن');
        $this->assertSame(0, $this->numbers($ad)['review_count']);
    }

    public function test_t_c_e9_02_05_approve_and_reject_are_audited_without_the_comment_text(): void
    {
        $ad = Ad::factory()->live()->create();
        $approved = $this->writeReview($ad, ['ad_stars' => 5, 'comment' => 'نص سري للموافقة']);
        $rejected = $this->writeReview($ad, ['ad_stars' => 1, 'comment' => 'نص سري للرفض']);

        $this->moderator()->postJson("/api/v1/admin/reviews/{$approved->id}/approve")->assertOk();
        $this->moderator()->postJson("/api/v1/admin/reviews/{$rejected->id}/reject", ['reason' => self::REASON])->assertOk();

        $approval = AuditEntry::query()->where('event', 'review.approved')->sole();
        $this->assertSame($approved->id, (int) $approval->subject_id);
        $this->assertEquals(['old' => ['الحالة' => 'pending'], 'new' => ['الحالة' => 'approved']], $approval->properties->all());

        $rejection = AuditEntry::query()->where('event', 'review.rejected')->sole();
        $this->assertSame($rejected->id, (int) $rejection->subject_id);
        $this->assertSame(self::REASON, $rejection->reason);
        $this->assertEquals(['old' => ['الحالة' => 'pending'], 'new' => ['الحالة' => 'rejected']], $rejection->properties->all());

        $stored = AuditEntry::query()->get()->toJson(JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('نص سري', $stored);
    }

    public function test_t_c_e9_02_06_bulk_approve_skips_reviews_that_are_not_pending(): void
    {
        $ad = Ad::factory()->live()->create();
        $first = Review::factory()->create(['ad_id' => $ad->id, 'ad_stars' => 5]);
        $second = Review::factory()->create(['ad_id' => $ad->id, 'ad_stars' => 3]);
        $approved = Review::factory()->approved()->create(['ad_id' => $ad->id, 'ad_stars' => 4]);
        $rejected = Review::factory()->rejected()->create(['ad_id' => $ad->id, 'ad_stars' => 1]);

        $this->moderator()->postJson('/api/v1/admin/reviews/bulk-approve', ['ids' => [$second->id, $first->id, $approved->id, $rejected->id, 999999]])
            ->assertOk()
            ->assertJsonPath('data.done', [$first->id, $second->id])
            ->assertJsonPath('data.skipped', [$approved->id, $rejected->id, 999999]);

        $this->assertSame('approved', $first->fresh()?->status->value);
        $this->assertSame('approved', $second->fresh()?->status->value);
        $this->assertSame('rejected', $rejected->fresh()?->status->value);
        $this->assertSame(2, AuditEntry::query()->where('event', 'review.approved')->count());
        // The approved review made before the batch counts too: a full recompute (D9).
        $this->assertSame(['review_count' => 3, 'good_review_count' => 2, 'rating_average' => 4.0], $this->numbers($ad));
    }

    public function test_t_c_e9_02_07_bulk_reject_uses_one_reason_and_writes_one_audit_entry_per_review(): void
    {
        Notification::fake();
        $reviews = Review::factory()->count(3)->create();
        $approved = Review::factory()->approved()->create();
        $ids = [...$reviews->pluck('id')->all(), $approved->id];

        $this->moderator()->postJson('/api/v1/admin/reviews/bulk-reject', ['ids' => $ids, 'reason' => self::REASON])
            ->assertOk()
            ->assertJsonPath('data.done', $reviews->pluck('id')->all())
            ->assertJsonPath('data.skipped', [$approved->id]);

        foreach ($reviews as $review) {
            $this->assertSame(['rejected', self::REASON], [$review->fresh()?->status->value, $review->fresh()?->rejection_reason]);
            Notification::assertSentTo($this->reviewer($review), ReviewRejectedNotification::class, fn (ReviewRejectedNotification $notification): bool => $notification->reason === self::REASON);
        }

        $entries = AuditEntry::query()->where('event', 'review.rejected')->get();
        $this->assertCount(3, $entries);
        $this->assertEqualsCanonicalizing($reviews->pluck('id')->all(), $entries->pluck('subject_id')->map(fn ($id): int => (int) $id)->all());
        $this->assertSame([self::REASON], $entries->pluck('reason')->unique()->values()->all());
        Notification::assertNothingSentTo($this->reviewer($approved));
        $this->assertSame('approved', $approved->fresh()?->status->value);
    }

    public function test_t_c_e9_02_08_bulk_actions_refuse_more_than_100_ids(): void
    {
        $review = Review::factory()->create();
        $tooMany = range(1, 101);

        foreach (['bulk-approve' => [], 'bulk-reject' => ['reason' => self::REASON]] as $action => $extra) {
            foreach ([['ids' => $tooMany], ['ids' => []], [], ['ids' => ['x']]] as $body) {
                $this->moderator()->postJson("/api/v1/admin/reviews/$action", $body + $extra)
                    ->assertStatus(422)
                    ->assertJsonPath('code', 'validation.failed');
            }
        }

        $this->assertSame('pending', $review->fresh()?->status->value);
        $this->assertSame(0, AuditEntry::query()->where('event', 'like', 'review.%')->count());

        $this->moderator()->postJson('/api/v1/admin/reviews/bulk-approve', ['ids' => [...range(900000, 900098), $review->id]])
            ->assertOk()
            ->assertJsonPath('data.done', [$review->id]);
    }

    public function test_t_c_e9_02_09_rejection_reason_must_be_10_to_500_characters(): void
    {
        $review = Review::factory()->create();

        foreach ([[], ['reason' => str_repeat('ا', 9)], ['reason' => str_repeat('ا', 501)]] as $body) {
            $this->moderator()->postJson("/api/v1/admin/reviews/{$review->id}/reject", $body)
                ->assertStatus(422)
                ->assertJsonPath('code', 'validation.failed')
                ->assertJsonValidationErrors('reason');
            $this->moderator()->postJson('/api/v1/admin/reviews/bulk-reject', ['ids' => [$review->id]] + $body)
                ->assertStatus(422)
                ->assertJsonValidationErrors('reason');
        }

        $this->assertSame('pending', $review->fresh()?->status->value);

        $this->moderator()->postJson("/api/v1/admin/reviews/{$review->id}/reject", ['reason' => str_repeat('ا', 10)])->assertOk();
        $other = Review::factory()->create();
        $this->moderator()->postJson('/api/v1/admin/reviews/bulk-reject', ['ids' => [$other->id], 'reason' => str_repeat('ا', 500)])->assertOk();
    }

    public function test_t_c_e9_02_10_rejection_notifies_the_reviewer_with_the_reason(): void
    {
        Notification::fake();
        $ad = Ad::factory()->live()->create(['title' => 'سيارة للبيع']);
        $rejected = Review::factory()->create(['ad_id' => $ad->id]);
        $approved = Review::factory()->create(['ad_id' => $ad->id]);

        $this->moderator()->postJson("/api/v1/admin/reviews/{$rejected->id}/reject", ['reason' => self::REASON])->assertOk();
        $this->moderator()->postJson("/api/v1/admin/reviews/{$approved->id}/approve")->assertOk();

        $reviewer = $this->reviewer($rejected);
        Notification::assertSentTo($reviewer, ReviewRejectedNotification::class, function (ReviewRejectedNotification $notification) use ($reviewer, $ad): bool {
            return $notification->via($reviewer) === ['database', 'mail']
                && $notification->toArray($reviewer) === ['event' => 'review_rejected', 'params' => ['ad_id' => $ad->id, 'title' => 'سيارة للبيع', 'reason' => self::REASON]];
        });
        Notification::assertNothingSentTo($this->reviewer($approved));
        Notification::assertCount(1);
    }

    public function test_t_c_e9_02_11_queue_is_oldest_first_and_filters_by_status_ad_and_date(): void
    {
        $ad = Ad::factory()->live()->create(['title' => 'شقة للإيجار']);
        $suspended = Ad::factory()->suspended()->create();
        $newest = Review::factory()->create(['ad_id' => $ad->id, 'created_at' => '2026-12-20 10:00:00', 'comment' => 'جيد', 'advertiser_stars' => 5]);
        $oldest = Review::factory()->create(['ad_id' => $suspended->id, 'created_at' => '2026-12-10 10:00:00']);
        $middle = Review::factory()->approved()->create(['ad_id' => $ad->id, 'created_at' => '2026-12-15 10:00:00']);

        $response = $this->moderator()->getJson('/api/v1/admin/reviews')->assertOk();
        $this->assertSame([$oldest->id, $middle->id, $newest->id], array_column($response->json('data'), 'id'));
        $this->assertSame(3, $response->json('meta.total'));

        $reviewer = $this->reviewer($newest);
        $response->assertJsonPath('data.2', [
            'id' => $newest->id,
            'ad' => ['id' => $ad->id, 'title' => 'شقة للإيجار', 'status' => 'live', 'deleted' => false],
            'reviewer' => ['id' => $reviewer->id, 'name' => $reviewer->name],
            'advertiser_id' => $ad->user_id,
            'ad_stars' => 4,
            'advertiser_stars' => 5,
            'comment' => 'جيد',
            'status' => 'pending',
            'rejection_reason' => null,
            'created_at' => $newest->fresh()?->created_at->toIso8601String(),
            'updated_at' => $newest->fresh()?->updated_at->toIso8601String(),
        ]);

        $ids = fn (string $query): array => array_column($this->moderator()->getJson("/api/v1/admin/reviews?$query")->assertOk()->json('data'), 'id');

        $this->assertSame([$oldest->id, $newest->id], $ids('status=pending'));
        $this->assertSame([$middle->id], $ids('status=approved'));
        $this->assertSame([$middle->id, $newest->id], $ids("ad_id={$ad->id}"));
        $this->assertSame([$middle->id], $ids('created_from=2026-12-11&created_to=2026-12-16'));
        $this->assertSame([$oldest->id], $ids('per_page=1'));

        $this->moderator()->getJson('/api/v1/admin/reviews?status=nonsense')->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $this->moderator()->getJson('/api/v1/admin/reviews?created_from=2026-12-15&created_to=2026-12-01')->assertStatus(422);

        // A pending review on a suspended ad can still be moderated (D15).
        $this->moderator()->postJson("/api/v1/admin/reviews/{$oldest->id}/approve")->assertOk()->assertJsonPath('data.ad.status', 'suspended');
        $this->moderator()->postJson("/api/v1/admin/reviews/{$oldest->id}/approve")->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->moderator()->postJson('/api/v1/admin/reviews/999999/approve')->assertStatus(404)->assertJsonPath('code', 'http.not_found');
    }

    public function test_t_c_e9_02_12_moderation_needs_reviews_moderate(): void
    {
        $review = Review::factory()->create();
        $calls = [
            ['getJson', '/api/v1/admin/reviews', []],
            ['postJson', "/api/v1/admin/reviews/{$review->id}/approve", []],
            ['postJson', "/api/v1/admin/reviews/{$review->id}/reject", ['reason' => self::REASON]],
            ['postJson', '/api/v1/admin/reviews/bulk-approve', ['ids' => [$review->id]]],
            ['postJson', '/api/v1/admin/reviews/bulk-reject', ['ids' => [$review->id], 'reason' => self::REASON]],
        ];

        foreach ($calls as [$method, $url, $body]) {
            $this->app['auth']->forgetGuards();
            app('tymon.jwt')->unsetToken();
            $this->withoutToken()->{$method}($url, $body)->assertStatus(401);
            $this->actingAsAdminWith(['ads.review'])->{$method}($url, $body)->assertStatus(403)->assertJsonPath('code', 'auth.forbidden');
            $this->actingAsUser(User::factory()->create(['status' => UserStatus::Active]))->{$method}($url, $body)->assertStatus(401);
        }

        $this->assertSame('pending', $review->fresh()?->status->value);
        $this->moderator()->getJson('/api/v1/admin/reviews')->assertOk();
    }

    public function test_d25_a_review_of_a_purged_ad_can_no_longer_be_decided(): void
    {
        Storage::fake('media');
        Notification::fake();
        $advertiser = User::factory()->create();
        $gone = Ad::factory()->live()->create(['user_id' => $advertiser->id]);
        $kept = Ad::factory()->live()->create(['user_id' => $advertiser->id]);
        $counted = Review::factory()->create(['ad_id' => $kept->id, 'advertiser_stars' => 4]);
        $this->moderator()->postJson("/api/v1/admin/reviews/{$counted->id}/approve")->assertOk();
        [$first, $second] = Review::factory()->count(2)->create(['ad_id' => $gone->id, 'advertiser_stars' => 1])->all();
        $gone->forceFill(['deleted_at' => now()->subMonths(2)])->save();
        $this->artisan('ads:purge')->assertSuccessful();
        $this->assertNull($first->fresh()?->ad_id);

        // Gone from the queue, refused one by one and skipped in bulk (D25).
        $this->assertSame([$counted->id], array_column($this->moderator()->getJson('/api/v1/admin/reviews')->assertOk()->json('data'), 'id'));
        $this->moderator()->postJson("/api/v1/admin/reviews/{$first->id}/approve")->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->moderator()->postJson("/api/v1/admin/reviews/{$first->id}/reject", ['reason' => self::REASON])->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->moderator()->postJson('/api/v1/admin/reviews/bulk-approve', ['ids' => [$first->id, $second->id]])
            ->assertOk()
            ->assertJsonPath('data.done', [])
            ->assertJsonPath('data.skipped', [$first->id, $second->id]);
        $this->moderator()->postJson('/api/v1/admin/reviews/bulk-reject', ['ids' => [$second->id], 'reason' => self::REASON])
            ->assertOk()
            ->assertJsonPath('data.skipped', [$second->id]);

        // The advertiser rating keeps only the review decided before; nothing is audited or sent.
        $this->assertSame('pending', $first->fresh()?->status->value);
        $this->assertSame('pending', $second->fresh()?->status->value);
        $rating = AdvertiserRating::query()->findOrFail($advertiser->id);
        $this->assertSame([4.0, 1], [(float) $rating->average, (int) $rating->count]);
        $this->assertSame(1, AuditEntry::query()->where('event', 'review.approved')->count());
        $this->assertSame(0, AuditEntry::query()->where('event', 'review.rejected')->count());
        Notification::assertNothingSent();
    }
}
