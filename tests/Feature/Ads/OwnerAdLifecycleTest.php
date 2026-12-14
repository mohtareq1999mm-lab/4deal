<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdRevision;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * TC-E3-05-01, 02, 04, 05, 06, 07, 10 and TC-E2-01-31 (pause): the owner pauses, resumes and deletes an ad.
 */
class OwnerAdLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        app(CategoryTree::class)->forget();
        $this->user = $this->signIn();
    }

    private function signIn(?User $user = null): User
    {
        $user ??= User::factory()->create(['status' => UserStatus::Active]);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken(JWTAuth::fromUser($user));

        return $user;
    }

    private function leaf(): Category
    {
        return Category::factory()->childOf(Category::factory()->create())->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function ad(string $state, array $attributes = []): Ad
    {
        return Ad::factory()->{$state}()->create($attributes + ['user_id' => $this->user->id, 'category_id' => $this->leaf()->id]);
    }

    public function test_t_c_e3_05_01_paused_ad_is_hidden_from_visitors_and_kept_for_the_owner(): void
    {
        $ad = $this->ad('live');

        $this->postJson("/api/v1/me/ads/{$ad->id}/pause")->assertOk()->assertJsonPath('data.status', 'paused');

        $this->assertSame(AdStatus::Paused, $ad->fresh()->status);
        $this->getJson("/api/v1/me/ads/{$ad->id}")->assertOk()->assertJsonPath('data.status', 'paused');
        $this->getJson('/api/v1/me/ads?status=paused')->assertOk()->assertJsonCount(1, 'data');

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withoutToken()->getJson("/api/v1/ads/{$ad->id}")->assertNotFound();
    }

    public function test_pause_runs_the_posting_check_and_leaves_the_ad_live_when_it_fails(): void
    {
        $main = Category::factory()->create();
        $ad = $this->ad('live', ['category_id' => $main->id]);

        $this->postJson("/api/v1/me/ads/{$ad->id}/pause")->assertStatus(422)->assertJsonPath('code', 'catalog.category_not_postable');

        $this->assertSame(AdStatus::Live, $ad->fresh()->status);
    }

    public function test_t_c_e3_05_02_resume_makes_the_ad_public_again(): void
    {
        $ad = $this->ad('paused');
        $revision = AdRevision::factory()->create(['ad_id' => $ad->id, 'category_id' => $ad->category_id]);

        $this->postJson("/api/v1/me/ads/{$ad->id}/resume")->assertOk()->assertJsonPath('data.status', 'live')->assertJsonPath('data.open_revision.id', $revision->id);

        $this->assertSame(AdStatus::Live, $ad->fresh()->status);
    }

    public function test_pause_and_resume_refuse_the_wrong_status(): void
    {
        $pending = $this->ad('pending');
        $live = $this->ad('live');

        $this->postJson("/api/v1/me/ads/{$pending->id}/pause")->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->postJson("/api/v1/me/ads/{$live->id}/resume")->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->postJson("/api/v1/me/ads/{$this->ad('expired')->id}/pause")->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
    }

    public function test_t_c_e2_01_31_owner_pauses_and_resumes_in_hidden_category(): void
    {
        $hidden = Category::factory()->childOf(Category::factory()->create())->hidden()->create();
        $ad = $this->ad('live', ['category_id' => $hidden->id]);

        $this->postJson("/api/v1/me/ads/{$ad->id}/pause")->assertOk()->assertJsonPath('data.status', 'paused');
        $this->postJson("/api/v1/me/ads/{$ad->id}/resume")->assertOk()->assertJsonPath('data.status', 'live');
    }

    public function test_t_c_e3_05_04_owner_deletes_a_pending_ad(): void
    {
        $ad = $this->ad('pending');

        $this->deleteJson("/api/v1/me/ads/{$ad->id}")->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null)->assertJsonPath('message', __('messages.ad_deleted'));

        $this->assertSoftDeleted($ad);
        $this->getJson("/api/v1/me/ads/{$ad->id}")->assertNotFound();
        $this->getJson('/api/v1/me/ads')->assertJsonCount(0, 'data');
    }

    public function test_a_rejected_ad_can_be_deleted(): void
    {
        $ad = $this->ad('rejected');

        $this->deleteJson("/api/v1/me/ads/{$ad->id}")->assertOk();
        $this->assertSoftDeleted($ad);
    }

    public function test_t_c_e3_05_05_ad_ever_approved_cannot_be_deleted(): void
    {
        foreach (['live', 'paused', 'expired'] as $state) {
            $ad = $this->ad($state);

            $this->deleteJson("/api/v1/me/ads/{$ad->id}")->assertStatus(409)->assertJsonPath('code', 'ads.delete_not_allowed');
            $this->assertNotSoftDeleted($ad);
            $this->getJson("/api/v1/me/ads/{$ad->id}")->assertJsonPath('data.can_delete', false);
        }
    }

    public function test_t_c_e3_05_06_deleting_a_pending_ad_frees_its_slot_once(): void
    {
        $ad = $this->ad('pending');
        $this->ad('pending');

        $this->getJson('/api/v1/me/allowance')->assertJsonPath('data.used', 2)->assertJsonPath('data.free', 0);

        $this->deleteJson("/api/v1/me/ads/{$ad->id}")->assertOk();
        $this->getJson('/api/v1/me/allowance')->assertJsonPath('data.used', 1)->assertJsonPath('data.free', 1);

        $this->deleteJson("/api/v1/me/ads/{$ad->id}")->assertNotFound();
        $this->getJson('/api/v1/me/allowance')->assertJsonPath('data.used', 1);
    }

    public function test_t_c_e3_05_07_deleting_a_rejected_ad_frees_nothing_more(): void
    {
        $this->ad('pending');
        $rejected = $this->ad('rejected');

        $this->getJson('/api/v1/me/allowance')->assertJsonPath('data.used', 1);
        $this->deleteJson("/api/v1/me/ads/{$rejected->id}")->assertOk();
        $this->getJson('/api/v1/me/allowance')->assertJsonPath('data.used', 1)->assertJsonPath('data.free', 1);
    }

    public function test_t_c_e3_05_10_other_users_cannot_pause_resume_or_delete(): void
    {
        $other = User::factory()->create(['status' => UserStatus::Active]);
        $live = $this->ad('live', ['user_id' => $other->id]);
        $paused = $this->ad('paused', ['user_id' => $other->id]);
        $pending = $this->ad('pending', ['user_id' => $other->id]);

        $this->postJson("/api/v1/me/ads/{$live->id}/pause")->assertNotFound();
        $this->postJson("/api/v1/me/ads/{$paused->id}/resume")->assertNotFound();
        $this->deleteJson("/api/v1/me/ads/{$pending->id}")->assertNotFound();

        $this->assertSame(AdStatus::Live, $live->fresh()->status);
        $this->assertSame(AdStatus::Paused, $paused->fresh()->status);
        $this->assertNotSoftDeleted($pending);
    }

    public function test_guests_are_refused(): void
    {
        $ad = $this->ad('live');
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withoutToken();

        $this->postJson("/api/v1/me/ads/{$ad->id}/pause")->assertUnauthorized();
        $this->postJson("/api/v1/me/ads/{$ad->id}/resume")->assertUnauthorized();
        $this->postJson("/api/v1/me/ads/{$ad->id}/renew")->assertUnauthorized();
        $this->deleteJson("/api/v1/me/ads/{$ad->id}")->assertUnauthorized();
    }
}
