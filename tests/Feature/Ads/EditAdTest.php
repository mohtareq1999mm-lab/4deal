<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Models\Admin;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Enums\ReviewType;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdFieldValue;
use Modules\Ads\Models\AdMedia;
use Modules\Ads\Models\AdRevision;
use Modules\Ads\Models\MediaUpload;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E3-04-01 to 10, 12, 13 and TC-E3-06-01 to 05: `PUT /api/v1/me/ads/{ad}`, `POST /api/v1/me/ads/{ad}/replace` and
 * the Admin approval of the revisions they create. TC-E2-01-31 (edit), TC-E2-04-11, TC-E2-06-07, 08, 12.
 */
class EditAdTest extends TestCase
{
    use RefreshDatabase;

    private Category $main;

    private Category $category;

    private Category $sibling;

    private CategoryField $requiredField;

    private CategoryField $numberField;

    private Location $area;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        $this->artisan('permissions:sync')->assertSuccessful();
        app(CategoryTree::class)->forget();

        $this->main = Category::factory()->create();
        $this->category = Category::factory()->childOf($this->main)->create();
        $this->sibling = Category::factory()->childOf($this->main)->create();
        CategoryField::factory()->for($this->main)->ofType('images')->system()->create(['settings' => ['max_files' => 3, 'max_size_mb' => 1]]);
        $this->requiredField = CategoryField::factory()->for($this->main)->ofType('short_text')->create(['is_required' => true]);
        $this->numberField = CategoryField::factory()->for($this->category)->ofType('number')->create();
        app(CategoryTree::class)->forget();

        $this->area = Location::factory()->areaOf(Location::factory()->create())->create();
        app(LocationTree::class)->forget();
        $this->user = User::factory()->create(['status' => UserStatus::Active]);
        $this->asUser();
    }

    private function asUser(): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($this->user));
    }

    private function asAdmin(): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions(['ads.review']);
        $admin = Admin::factory()->create()->assignRole($role);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    private function storedUpload(): MediaUpload
    {
        $upload = MediaUpload::factory()->create(['user_id' => $this->user->id]);
        $canvas = imagecreatetruecolor(8, 8);
        ob_start();
        imagepng($canvas);
        Storage::disk('media')->put($upload->path, (string) ob_get_clean());

        return $upload;
    }

    /**
     * A published ad with a value and one gallery image, as approval leaves it.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function publishedAd(string $state = 'live', array $attributes = []): Ad
    {
        $ad = Ad::factory()->{$state}()->create($attributes + [
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'area_id' => $this->area->id,
            'title' => 'عنوان الإعلان المنشور',
        ]);
        AdFieldValue::query()->create(['ad_id' => $ad->id, 'category_field_id' => $this->requiredField->id, 'value_text' => 'قديم']);

        return $ad;
    }

    private function attachGalleryImage(Ad $ad): MediaUpload
    {
        $upload = $this->storedUpload();
        $upload->update(['ad_id' => $ad->id, 'attached_at' => now()]);
        AdMedia::query()->create(['ad_id' => $ad->id, 'media_upload_id' => $upload->id, 'kind' => 'image', 'path' => $upload->path, 'position' => 0, 'size' => 2000, 'mime' => 'image/png']);

        return $upload;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function body(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'عنوان معدل للإعلان',
            'description' => 'وصف جديد للإعلان.',
            'price' => 5000,
            'area_id' => $this->area->id,
            'phone' => '01001234567',
            'whatsapp' => null,
            'show_phone' => true,
            'show_whatsapp' => false,
            'values' => [$this->requiredField->id => 'جديد', $this->numberField->id => 7],
            'gallery' => [],
        ];
    }

    private function edit(Ad $ad, array $overrides = []): TestResponse
    {
        return $this->asUser()->putJson("/api/v1/me/ads/{$ad->id}", $this->body($overrides));
    }

    private function replace(Ad $ad, array $overrides = []): TestResponse
    {
        return $this->asUser()->postJson("/api/v1/me/ads/{$ad->id}/replace", $this->body(['category_id' => $this->sibling->id] + $overrides));
    }

    private function approve(Ad $ad): TestResponse
    {
        return $this->asAdmin()->postJson("/api/v1/admin/ads/{$ad->id}/approve");
    }

    private function reject(Ad $ad): TestResponse
    {
        return $this->asAdmin()->postJson("/api/v1/admin/ads/{$ad->id}/reject", ['reason' => 'مخالف']);
    }

    public function test_t_c_e3_04_01_edit_of_live_ad_creates_an_open_revision(): void
    {
        $ad = $this->publishedAd();

        $this->edit($ad)->assertOk()
            ->assertJsonPath('data.title', 'عنوان الإعلان المنشور')
            ->assertJsonPath('data.open_revision.type', 'edit')
            ->assertJsonPath('data.open_revision.status', 'open')
            ->assertJsonPath('data.open_revision.proposed.title', 'عنوان معدل للإعلان');

        $revision = AdRevision::query()->where('ad_id', $ad->id)->sole();
        $this->assertSame('open', $revision->status);
        $this->assertSame($this->category->id, $revision->category_id);
        $this->assertSame('edit', ReviewType::of($ad->refresh()->load('openRevision'))->value);
    }

    public function test_t_c_e3_04_02_visitors_see_the_approved_version_until_approval(): void
    {
        $ad = $this->publishedAd();
        $this->attachGalleryImage($ad);

        $this->edit($ad, ['title' => 'عنوان جديد تماما', 'price' => 1])->assertOk();

        $ad->refresh();
        $this->assertSame('عنوان الإعلان المنشور', $ad->title);
        $this->assertSame(AdStatus::Live, $ad->status);
        $this->assertSame('قديم', AdFieldValue::query()->where('ad_id', $ad->id)->value('value_text'));

        $this->approve($ad)->assertOk()->assertJsonPath('data.title', 'عنوان جديد تماما');
        $this->assertSame(1, $ad->refresh()->price);
        $this->assertSame('جديد', AdFieldValue::query()->where('ad_id', $ad->id)->where('category_field_id', $this->requiredField->id)->value('value_text'));
        $this->assertSame(1, AdFieldValue::query()->where('ad_id', $ad->id)->where('category_field_id', $this->requiredField->id)->count());
    }

    public function test_t_c_e3_04_03_edit_uses_no_slot_and_keeps_dates(): void
    {
        $this->publishedAd();
        $ad = $this->publishedAd();
        $published = $ad->published_at->toIso8601String();
        $expires = $ad->expires_at->toIso8601String();

        $this->edit($ad)->assertOk();
        $this->approve($ad)->assertOk();

        $this->asUser()->getJson('/api/v1/me/allowance')->assertJsonPath('data.used', 2);
        $ad->refresh();
        $this->assertSame($published, $ad->published_at->toIso8601String());
        $this->assertSame($expires, $ad->expires_at->toIso8601String());
        $this->assertSame(AdStatus::Live, $ad->status);
    }

    public function test_t_c_e3_04_04_rejected_edit_keeps_the_approved_version_live(): void
    {
        $ad = $this->publishedAd();
        $this->edit($ad)->assertOk();

        $this->reject($ad)->assertOk()->assertJsonPath('data.status', 'live')->assertJsonPath('data.title', 'عنوان الإعلان المنشور');

        $this->asUser()->getJson("/api/v1/me/ads/{$ad->id}")->assertOk()
            ->assertJsonPath('data.open_revision.status', 'rejected')
            ->assertJsonPath('data.open_revision.reason', 'مخالف');
    }

    public function test_t_c_e3_04_05_new_edit_supersedes_the_open_revision(): void
    {
        $ad = $this->publishedAd();
        $this->edit($ad, ['title' => 'التعديل الأول للعنوان'])->assertOk();
        $this->edit($ad, ['title' => 'التعديل الثاني للعنوان'])->assertOk();

        $this->assertSame(['superseded', 'open'], AdRevision::query()->where('ad_id', $ad->id)->orderBy('id')->pluck('status')->all());
        $this->assertSame('التعديل الثاني للعنوان', AdRevision::query()->where('status', 'open')->sole()->payload['title']);
    }

    public function test_t_c_e3_04_06_edit_cannot_change_the_category(): void
    {
        $ad = $this->publishedAd();
        $this->edit($ad, ['category_id' => $this->sibling->id])->assertOk();
        $this->assertArrayNotHasKey('category_id', AdRevision::query()->sole()->payload);

        $this->approve($ad)->assertOk()->assertJsonPath('data.category.id', $this->category->id);
        $this->assertSame($this->category->id, $ad->refresh()->category_id);
    }

    public function test_t_c_e3_04_07_approved_replacement_is_a_new_ad_with_inherited_dates(): void
    {
        $ad = $this->publishedAd('paused');
        $this->replace($ad)->assertOk()->assertJsonPath('data.open_revision.type', 'replace');
        $this->assertSame(1, Ad::query()->count());

        $response = $this->approve($ad)->assertOk();
        $newId = $response->json('data.id');

        $this->assertNotSame($ad->id, $newId);
        $new = Ad::query()->findOrFail($newId);
        $this->assertSame($this->sibling->id, $new->category_id);
        $this->assertSame(AdStatus::Paused, $new->status);
        $this->assertSame($ad->published_at->toIso8601String(), $new->published_at->toIso8601String());
        $this->assertSame($ad->expires_at->toIso8601String(), $new->expires_at->toIso8601String());
        $this->assertSame($this->user->id, $new->user_id);
        $this->assertSame('جديد', AdFieldValue::query()->where('ad_id', $newId)->where('category_field_id', $this->requiredField->id)->value('value_text'));
        $this->asUser()->getJson('/api/v1/me/allowance')->assertJsonPath('data.used', 1);
    }

    public function test_t_c_e3_04_08_old_ad_is_soft_deleted_and_its_link_answers_404(): void
    {
        $ad = $this->publishedAd();
        $this->replace($ad)->assertOk();
        $newId = $this->approve($ad)->json('data.id');

        $this->assertSoftDeleted('ads', ['id' => $ad->id, 'replaced_by_id' => $newId]);
        $this->asUser()->getJson("/api/v1/me/ads/{$ad->id}")->assertStatus(404);
        $this->asAdmin()->getJson("/api/v1/admin/ads/{$ad->id}")->assertStatus(404);
    }

    public function test_t_c_e3_04_09_replacement_of_expired_ad_stays_expired(): void
    {
        $ad = $this->publishedAd('expired');
        $this->replace($ad)->assertOk();

        $this->approve($ad)->assertOk()->assertJsonPath('data.status', 'expired');
    }

    public function test_t_c_e3_04_10_edit_keeps_existing_media_and_adds_uploads(): void
    {
        $ad = $this->publishedAd();
        $kept = $this->attachGalleryImage($ad);
        $dropped = $this->attachGalleryImage($ad);
        AdMedia::query()->where('media_upload_id', $dropped->id)->update(['position' => 1]);
        $fresh = $this->storedUpload();

        $this->edit($ad, ['gallery' => [$kept->id, $fresh->id]])->assertOk();

        $this->assertSame(2, AdMedia::query()->where('ad_id', $ad->id)->count());
        $this->assertSame($ad->id, $kept->refresh()->ad_id);
        $this->assertNull($fresh->refresh()->ad_id);
        $this->assertNotNull($fresh->ad_revision_id);

        $this->approve($ad)->assertOk();

        $this->assertSame([$kept->id, $fresh->id], AdMedia::query()->where('ad_id', $ad->id)->orderBy('position')->pluck('media_upload_id')->all());
        $this->assertSame($ad->id, $fresh->refresh()->ad_id);
        Storage::disk('media')->assertExists($kept->path);
        Storage::disk('media')->assertExists($fresh->path);
        Storage::disk('media')->assertMissing($dropped->path);
        $this->assertDatabaseMissing('media_uploads', ['id' => $dropped->id]);
    }

    public function test_t_c_e3_04_12_approval_after_a_move_never_changes_category_and_ignores_old_values(): void
    {
        $ad = $this->publishedAd();
        $this->edit($ad)->assertOk();
        $otherMain = Category::factory()->create();
        $other = Category::factory()->childOf($otherMain)->create();
        CategoryField::factory()->for($otherMain)->ofType('short_text')->create(['is_required' => false]);
        app(CategoryTree::class)->forget();
        $ad->update(['category_id' => $other->id]);

        $this->approve($ad)->assertOk()->assertJsonPath('data.category.id', $other->id);

        $this->assertSame($other->id, $ad->refresh()->category_id);
        $this->assertSame('عنوان معدل للإعلان', $ad->title);
        $this->assertSame('قديم', AdFieldValue::query()->where('ad_id', $ad->id)->where('category_field_id', $this->requiredField->id)->value('value_text'));
        $this->assertSame(0, AdFieldValue::query()->where('ad_id', $ad->id)->where('category_field_id', $this->numberField->id)->count());
    }

    public function test_t_c_e3_04_13_approved_edit_on_expired_ad_keeps_it_expired(): void
    {
        $ad = $this->publishedAd('expired');
        $this->edit($ad)->assertOk();

        $this->approve($ad)->assertOk()->assertJsonPath('data.status', 'expired')->assertJsonPath('data.title', 'عنوان معدل للإعلان');
    }

    public function test_pending_ad_is_edited_in_place_and_keeps_its_queue_position(): void
    {
        $ad = Ad::factory()->create(['user_id' => $this->user->id, 'category_id' => $this->category->id, 'area_id' => $this->area->id, 'submitted_at' => now()->subDays(2)]);

        $this->edit($ad)->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.title', 'عنوان معدل للإعلان')->assertJsonPath('data.open_revision', null);

        $this->assertSame(0, AdRevision::query()->count());
        $this->assertTrue($ad->refresh()->submitted_at->lessThan(now()->subDay()));
    }

    public function test_edit_is_refused_for_other_users_suspended_and_invalid_input(): void
    {
        $foreign = Ad::factory()->live()->create(['category_id' => $this->category->id]);
        $suspended = $this->publishedAd('suspended', ['suspension_mode' => 'final']);
        $ad = $this->publishedAd();

        $this->edit($foreign)->assertStatus(404);
        $this->edit($suspended)->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->edit($ad, ['values' => [$this->numberField->id => 3]])->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $this->edit($ad, ['phone' => null, 'whatsapp' => null])->assertStatus(422)->assertJsonPath('code', 'ads.contact_required');
        $this->asUser()->postJson("/api/v1/me/ads/{$ad->id}/replace", $this->body(['category_id' => $this->main->id]))->assertStatus(422)->assertJsonPath('code', 'catalog.category_not_postable');
        $this->asUser()->postJson("/api/v1/me/ads/{$this->pendingId()}/replace", $this->body(['category_id' => $this->sibling->id]))->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->assertSame(0, AdRevision::query()->count());
    }

    private function pendingId(): int
    {
        return Ad::factory()->create(['user_id' => $this->user->id, 'category_id' => $this->category->id])->id;
    }

    public function test_t_c_e2_01_31_owner_edits_in_hidden_category(): void
    {
        $ad = $this->publishedAd();
        $this->category->update(['hidden_at' => now()]);
        app(CategoryTree::class)->forget();

        $this->edit($ad)->assertOk()->assertJsonPath('data.open_revision.type', 'edit');
        $this->approve($ad)->assertOk()->assertJsonPath('data.title', 'عنوان معدل للإعلان');
    }

    public function test_t_c_e2_04_11_images_kept_after_move_and_reduced_at_next_edit(): void
    {
        $ad = $this->publishedAd();
        $uploads = [$this->attachGalleryImage($ad), $this->attachGalleryImage($ad), $this->attachGalleryImage($ad)];
        $limited = Category::factory()->childOf($other = Category::factory()->create())->create();
        CategoryField::factory()->for($other)->ofType('images')->system()->create(['settings' => ['max_files' => 1, 'max_size_mb' => 1]]);
        CategoryField::factory()->for($other)->ofType('short_text')->create(['is_required' => false]);
        app(CategoryTree::class)->forget();
        $ad->update(['category_id' => $limited->id]);

        $this->assertSame(3, AdMedia::query()->where('ad_id', $ad->id)->count());
        $this->edit($ad, ['values' => [], 'gallery' => array_map(fn (MediaUpload $upload): int => $upload->id, $uploads)])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['gallery']]);
        $this->edit($ad, ['values' => [], 'gallery' => [$uploads[0]->id]])->assertOk();
    }

    public function test_t_c_e2_06_07_add_remove_rename_field_while_ads_are_live(): void
    {
        $ad = $this->publishedAd();
        $added = CategoryField::factory()->for($this->category)->ofType('short_text')->create(['is_required' => false]);
        $this->numberField->delete();
        $this->requiredField->update(['name' => ['ar' => 'اسم جديد', 'en' => 'Renamed']]);
        app(CategoryTree::class)->forget();

        $this->edit($ad, ['values' => [$this->requiredField->id => 'نص', $added->id => 'مضاف', $this->numberField->id => 4]])->assertOk();
        $this->approve($ad)->assertOk();

        $this->assertSame('مضاف', AdFieldValue::query()->where('ad_id', $ad->id)->where('category_field_id', $added->id)->value('value_text'));
        $this->assertSame('نص', AdFieldValue::query()->where('ad_id', $ad->id)->where('category_field_id', $this->requiredField->id)->value('value_text'));
    }

    public function test_t_c_e2_06_08_new_required_field_asked_at_next_edit(): void
    {
        $ad = $this->publishedAd();
        $required = CategoryField::factory()->for($this->category)->ofType('short_text')->create(['is_required' => true]);
        app(CategoryTree::class)->forget();

        $this->asUser()->getJson("/api/v1/me/ads/{$ad->id}")->assertOk()->assertJsonPath('data.status', 'live');
        $this->edit($ad)->assertStatus(422)->assertJsonStructure(['errors' => ['values.'.$required->id]]);
        $this->edit($ad, ['values' => [$this->requiredField->id => 'نص', $required->id => 'مطلوب']])->assertOk();
    }

    public function test_t_c_e2_06_12_old_values_after_move_handled_at_next_edit(): void
    {
        $ad = $this->publishedAd();
        AdFieldValue::query()->create(['ad_id' => $ad->id, 'category_field_id' => $this->numberField->id, 'value_number' => 9]);
        $ad->update(['category_id' => $this->sibling->id]);

        $this->edit($ad, ['values' => [$this->requiredField->id => 'نص', $this->numberField->id => 5]])->assertOk();
        $this->approve($ad)->assertOk();

        $this->assertEquals(9, AdFieldValue::query()->where('ad_id', $ad->id)->where('category_field_id', $this->numberField->id)->value('value_number'));
        $this->assertSame('نص', AdFieldValue::query()->where('ad_id', $ad->id)->where('category_field_id', $this->requiredField->id)->value('value_text'));
    }

    public function test_t_c_e3_06_01_rejected_ad_is_edited_and_sent_back_to_review(): void
    {
        $ad = Ad::factory()->rejected()->create(['user_id' => $this->user->id, 'category_id' => $this->category->id, 'area_id' => $this->area->id]);

        $this->edit($ad)->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.title', 'عنوان معدل للإعلان');

        $this->assertSame(0, AdRevision::query()->count());
        $this->asAdmin()->getJson('/api/v1/admin/ads/review-queue')->assertOk()->assertJsonPath('data.0.type', 'resubmit');
    }

    public function test_t_c_e3_06_02_resubmission_takes_a_slot_again(): void
    {
        $ad = Ad::factory()->rejected()->create(['user_id' => $this->user->id, 'category_id' => $this->category->id, 'area_id' => $this->area->id]);
        $this->asUser()->getJson('/api/v1/me/allowance')->assertJsonPath('data.used', 0);

        $this->edit($ad)->assertOk();

        $this->asUser()->getJson('/api/v1/me/allowance')->assertJsonPath('data.used', 1);
    }

    public function test_t_c_e3_06_03_resubmission_with_no_free_slot_is_refused(): void
    {
        $ad = Ad::factory()->rejected()->create(['user_id' => $this->user->id, 'category_id' => $this->category->id, 'area_id' => $this->area->id]);
        Ad::factory()->live()->count(2)->create(['user_id' => $this->user->id]);

        $this->edit($ad)->assertStatus(409)->assertJsonPath('code', 'ads.no_free_slot');

        $this->assertSame(AdStatus::Rejected, $ad->refresh()->status);
        $this->assertNotSame('عنوان معدل للإعلان', $ad->title);
    }

    public function test_t_c_e3_06_04_slot_count_stays_correct_through_reject_and_resend(): void
    {
        $ad = Ad::factory()->create(['user_id' => $this->user->id, 'category_id' => $this->category->id, 'area_id' => $this->area->id]);
        $used = fn (): int => $this->asUser()->getJson('/api/v1/me/allowance')->json('data.used');
        $this->assertSame(1, $used());

        $this->reject($ad)->assertOk();
        $this->assertSame(0, $used());

        $this->edit($ad)->assertOk();
        $this->assertSame(1, $used());

        $this->edit($ad, ['title' => 'عنوان آخر للإعلان'])->assertOk();
        $this->assertSame(1, $used());
    }

    public function test_t_c_e3_06_05_rejected_revision_of_published_ad_is_resent_without_slot(): void
    {
        $this->publishedAd();
        $ad = $this->publishedAd();
        $this->edit($ad)->assertOk();
        $this->reject($ad)->assertOk();

        $this->edit($ad, ['title' => 'عنوان مصحح للإعلان'])->assertOk()->assertJsonPath('data.open_revision.status', 'open');

        $this->assertSame(['rejected', 'open'], AdRevision::query()->where('ad_id', $ad->id)->orderBy('id')->pluck('status')->all());
        $this->asUser()->getJson('/api/v1/me/allowance')->assertJsonPath('data.used', 2);
    }

    public function test_t_c_e2_01_31_owner_resubmits_in_hidden_category(): void
    {
        $ad = Ad::factory()->rejected()->create(['user_id' => $this->user->id, 'category_id' => $this->category->id, 'area_id' => $this->area->id]);
        $this->category->update(['hidden_at' => now()]);
        app(CategoryTree::class)->forget();

        $this->edit($ad)->assertOk()->assertJsonPath('data.status', 'pending');
    }

    public function test_queue_diff_lists_only_the_fields_the_edit_changes(): void
    {
        $ad = $this->publishedAd('live', ['price' => 5000, 'description' => 'وصف جديد للإعلان.', 'phone' => '+201001234567', 'show_phone' => true, 'show_whatsapp' => false]);
        $image = $this->attachGalleryImage($ad);

        $this->edit($ad, ['title' => 'عنوان معدل للإعلان', 'values' => [$this->requiredField->id => 'قديم'], 'gallery' => [$image->id]])->assertOk();

        $this->asAdmin()->getJson('/api/v1/admin/ads/review-queue')->assertOk()
            ->assertJsonPath('data.0.type', 'edit')
            ->assertJsonPath('data.0.changed', ['title'])
            ->assertJsonPath('data.0.current.title', 'عنوان الإعلان المنشور');
    }
}
