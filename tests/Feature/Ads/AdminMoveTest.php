<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Modules\Admin\Models\Admin;
use Modules\Ads\Events\AdMoved;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdFieldValue;
use Modules\Ads\Models\AdMoveBatch;
use Modules\Ads\Models\AdRevision;
use Modules\Ads\Notifications\AdMovedNotification;
use Modules\Audit\Models\AuditEntry;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Services\CategoryFieldValidator;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Enums\UserStatus;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E3-07-01 to 06, 09, 12 and TC-E2-06-12: the Admin moves one ad or a batch of ads to another leaf category.
 */
class AdminMoveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
        app(CategoryTree::class)->forget();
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

    private function mover(): static
    {
        return $this->actingAsAdminWith(['ads.move']);
    }

    private function leaf(): Category
    {
        return Category::factory()->childOf(Category::factory()->create())->create();
    }

    public function test_t_c_e3_07_01_admin_moves_an_ad_to_another_leaf(): void
    {
        $ad = Ad::factory()->live()->create(['category_id' => $this->leaf()->id]);
        $target = $this->leaf();

        $this->mover()->postJson("/api/v1/admin/ads/{$ad->id}/move", ['category_id' => $target->id])
            ->assertOk()->assertJsonPath('data.id', $ad->id)->assertJsonPath('data.category.id', $target->id);

        $this->assertSame($target->id, $ad->fresh()->category_id);
        $this->mover()->postJson('/api/v1/admin/ads/999999/move', ['category_id' => $target->id])->assertStatus(404)->assertJsonPath('code', 'http.not_found');
        $this->mover()->postJson("/api/v1/admin/ads/{$ad->id}/move", [])->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $this->mover()->postJson("/api/v1/admin/ads/{$ad->id}/move", ['category_id' => 999999])->assertStatus(422);
    }

    public function test_t_c_e3_07_02_target_must_accept_new_ads(): void
    {
        $ad = Ad::factory()->live()->create(['category_id' => $this->leaf()->id]);
        $main = Category::factory()->create();
        $withChild = $this->leaf();
        Category::factory()->childOf($withChild)->create();
        $hidden = $this->leaf();
        $hidden->forceFill(['hidden_at' => now()])->save();
        $before = $ad->category_id;

        foreach ([$main, $withChild, $hidden] as $bad) {
            $this->mover()->postJson("/api/v1/admin/ads/{$ad->id}/move", ['category_id' => $bad->id])
                ->assertStatus(422)->assertJsonPath('code', 'catalog.category_not_postable');
        }

        $this->assertSame($before, $ad->fresh()->category_id);
        $this->assertSame(0, AuditEntry::query()->where('event', 'ad.moved')->count());
    }

    public function test_t_c_e3_07_03_ad_stays_live_and_old_values_are_kept_hidden(): void
    {
        $old = $this->leaf();
        $target = $this->leaf();
        $field = CategoryField::factory()->for($old)->ofType('short_text')->create();
        $ad = Ad::factory()->live()->create(['category_id' => $old->id]);
        AdFieldValue::query()->create(['ad_id' => $ad->id, 'category_field_id' => $field->id, 'value_text' => 'قيمة قديمة']);
        $publishedAt = $ad->published_at->toIso8601String();

        $this->mover()->postJson("/api/v1/admin/ads/{$ad->id}/move", ['category_id' => $target->id])->assertOk();

        $fresh = $ad->fresh();
        $this->assertSame('live', $fresh->status->value);
        $this->assertSame($publishedAt, $fresh->published_at->toIso8601String());
        $this->assertSame(1, AdFieldValue::query()->where('ad_id', $ad->id)->count());

        $owner = $ad->user;
        $owner->forceFill(['status' => UserStatus::Active])->save();
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken(JWTAuth::fromUser($owner))->getJson("/api/v1/me/ads/{$ad->id}")
            ->assertOk()->assertJsonPath('data.status', 'live')->assertJsonPath('data.category.id', $target->id)
            ->assertJsonMissingPath("data.values.{$field->id}");
    }

    public function test_t_c_e3_07_04_owner_is_emailed_after_a_single_move(): void
    {
        Notification::fake();
        $ad = Ad::factory()->live()->create(['category_id' => $this->leaf()->id]);

        $this->mover()->postJson("/api/v1/admin/ads/{$ad->id}/move", ['category_id' => $this->leaf()->id])->assertOk();

        Notification::assertSentTo($ad->user, AdMovedNotification::class, fn (AdMovedNotification $notification): bool => $notification->adTitle === $ad->title);
        Notification::assertCount(1);
    }

    public function test_t_c_e3_07_05_move_is_audited_and_ad_moved_fires(): void
    {
        Event::fake([AdMoved::class]);
        $old = $this->leaf();
        $target = $this->leaf();
        $ad = Ad::factory()->live()->create(['category_id' => $old->id]);

        $this->mover()->postJson("/api/v1/admin/ads/{$ad->id}/move", ['category_id' => $target->id])->assertOk();

        $entry = AuditEntry::query()->where('event', 'ad.moved')->sole();
        $this->assertSame($ad->id, $entry->subject_id);
        Event::assertDispatched(AdMoved::class, fn (AdMoved $event): bool => $event->adId === $ad->id && $event->oldCategoryId === $old->id && $event->newCategoryId === $target->id);
    }

    public function test_t_c_e3_07_06_open_revision_is_kept_after_a_move(): void
    {
        $ad = Ad::factory()->live()->create(['category_id' => $this->leaf()->id]);
        $revision = AdRevision::factory()->create(['ad_id' => $ad->id, 'category_id' => $ad->category_id]);
        $target = $this->leaf();

        $this->mover()->postJson("/api/v1/admin/ads/{$ad->id}/move", ['category_id' => $target->id])->assertOk();

        $this->assertSame('open', $revision->fresh()->status);
        $this->assertSame($ad->category_id, $revision->fresh()->category_id);
        $this->assertSame($target->id, $ad->fresh()->category_id);
    }

    public function test_t_c_e3_07_09_batch_move_of_a_selection_reports_failures(): void
    {
        Notification::fake();
        $target = $this->leaf();
        $first = Ad::factory()->live()->create(['category_id' => $this->leaf()->id]);
        $second = Ad::factory()->create(['category_id' => $this->leaf()->id]);
        $gone = Ad::factory()->live()->create();
        $gone->delete();

        $id = $this->mover()->postJson('/api/v1/admin/ads/move-batches', ['target_category_id' => $target->id, 'ad_ids' => [$first->id, $second->id, $gone->id]])
            ->assertStatus(202)->assertJsonPath('data.status', 'queued')->json('data.id');

        $this->mover()->getJson("/api/v1/admin/ads/move-batches/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'done')
            ->assertJsonPath('data.total', 3)
            ->assertJsonPath('data.moved', 2)
            ->assertJsonPath('data.target_category.id', $target->id)
            ->assertJsonPath('data.failed.0.ad_id', $gone->id)
            ->assertJsonPath('data.failed.0.code', 'http.not_found');
        $this->assertSame([$target->id, $target->id], [$first->fresh()->category_id, $second->fresh()->category_id]);

        $bad = Category::factory()->create();
        $this->mover()->postJson('/api/v1/admin/ads/move-batches', ['target_category_id' => $bad->id, 'ad_ids' => [$first->id]])
            ->assertStatus(422)->assertJsonPath('code', 'catalog.category_not_postable');
        $this->mover()->postJson('/api/v1/admin/ads/move-batches', ['target_category_id' => $target->id])->assertStatus(422);
        $this->mover()->postJson('/api/v1/admin/ads/move-batches', ['target_category_id' => $target->id, 'ad_ids' => [$first->id], 'source_category_id' => $first->category_id])->assertStatus(422);
        $this->mover()->getJson('/api/v1/admin/ads/move-batches/999999')->assertStatus(404);
        $this->assertSame(1, AdMoveBatch::query()->count());
    }

    public function test_t_c_e3_07_12_move_routes_need_ads_move(): void
    {
        $ad = Ad::factory()->live()->create(['category_id' => $this->leaf()->id]);
        $target = $this->leaf();
        $batch = AdMoveBatch::query()->create(['admin_id' => Admin::factory()->create()->id, 'target_category_id' => $target->id, 'ad_ids' => [$ad->id], 'status' => 'queued']);

        $this->postJson("/api/v1/admin/ads/{$ad->id}/move", ['category_id' => $target->id])->assertStatus(401);

        foreach (['review' => 'ads.review', 'suspend' => 'ads.suspend'] as $permission) {
            $client = $this->actingAsAdminWith([$permission]);
            $client->postJson("/api/v1/admin/ads/{$ad->id}/move", ['category_id' => $target->id])->assertStatus(403);
            $client->postJson('/api/v1/admin/ads/move-batches', ['target_category_id' => $target->id, 'ad_ids' => [$ad->id]])->assertStatus(403);
            $client->getJson("/api/v1/admin/ads/move-batches/{$batch->id}")->assertStatus(403);
        }

        $this->assertNotSame($target->id, $ad->fresh()->category_id);
    }

    public function test_t_c_e2_06_12_old_values_after_ad_move_handled_at_next_edit(): void
    {
        $old = $this->leaf();
        $target = $this->leaf();
        $oldField = CategoryField::factory()->for($old)->ofType('short_text')->create();
        $newField = CategoryField::factory()->for($target)->ofType('short_text')->create(['is_required' => true]);
        $ad = Ad::factory()->live()->create(['category_id' => $old->id]);
        AdFieldValue::query()->create(['ad_id' => $ad->id, 'category_field_id' => $oldField->id, 'value_text' => 'قيمة قديمة']);

        $this->mover()->postJson("/api/v1/admin/ads/{$ad->id}/move", ['category_id' => $target->id])->assertOk();

        // The ad stays live with no value for the new required field; the old value is stored, hidden, never deleted.
        $this->assertSame('live', $ad->fresh()->status->value);
        $this->assertSame(['قيمة قديمة'], AdFieldValue::query()->where('ad_id', $ad->id)->pluck('value_text')->all());
        $this->assertSame(0, AdFieldValue::query()->where('ad_id', $ad->id)->where('category_field_id', $newField->id)->count());
        $validator = app(CategoryFieldValidator::class);
        $this->assertArrayNotHasKey($oldField->id, $validator->fieldTypes($ad->fresh()->category));
        $this->assertContains($newField->id, $validator->missingRequired($ad->fresh()->category, []));
    }
}
