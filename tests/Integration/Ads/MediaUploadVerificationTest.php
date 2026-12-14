<?php

namespace Tests\Integration\Ads;

use App\Support\Api\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\MediaUpload;
use Modules\Ads\Services\MediaUploadService;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Models\User;
use Tests\TestCase;

/**
 * TC-E3-01-10 and TC-E3-01-11: what the server checks on a stored upload before it is attached (D37).
 */
class MediaUploadVerificationTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private CategoryField $videoField;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        app(CategoryTree::class)->forget();

        $main = Category::factory()->create();
        $this->category = Category::factory()->childOf($main)->create();
        CategoryField::factory()->for($main)->ofType('images')->system()->create(['settings' => ['max_files' => 3, 'max_size_mb' => 1]]);
        $this->videoField = CategoryField::factory()->for($this->category)->ofType('video')->create(['settings' => ['mode' => 'upload', 'max_files' => 1, 'max_size_mb' => 1]]);
    }

    private function png(int $padBytes = 0): string
    {
        $canvas = imagecreatetruecolor(8, 8);
        ob_start();
        imagepng($canvas);

        return (string) ob_get_clean().str_repeat("\0", $padBytes);
    }

    private function mp4(): string
    {
        return "\x00\x00\x00\x20ftypisom\x00\x00\x02\x00isomiso2avc1mp41";
    }

    /**
     * An upload row whose object is already on the disk (the client did its PUT).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function stored(User $user, ?string $bytes, array $attributes = []): MediaUpload
    {
        $upload = MediaUpload::factory()->create(['user_id' => $user->id] + $attributes);

        if ($bytes !== null) {
            Storage::disk('media')->put($upload->path, $bytes);
        }

        return $upload;
    }

    private function refusedWith(MediaUpload $upload, User $user, string $reason): void
    {
        try {
            app(MediaUploadService::class)->verify($user, $this->category, [$upload->id]);
            $this->fail('The upload was accepted.');
        } catch (ApiException $exception) {
            $this->assertSame('media.invalid_upload', $exception->errorCode->value);
            $this->assertSame([$upload->id => $reason], $exception->errors['uploads']);
        }
    }

    public function test_a_good_upload_is_verified_and_attaching_marks_it_used(): void
    {
        $user = User::factory()->create();
        $upload = $this->stored($user, $this->png());
        $service = app(MediaUploadService::class);

        $verified = $service->verify($user, $this->category, [$upload->id]);
        $this->assertSame([$upload->id], $verified->pluck('id')->all());
        $this->assertNull($upload->fresh()->attached_at);

        $ad = Ad::factory()->create(['user_id' => $user->id, 'category_id' => $this->category->id]);
        $service->attach($verified, adId: $ad->id);

        $this->assertNotNull($upload->fresh()->attached_at);
        $this->assertSame($ad->id, $upload->fresh()->ad_id);
        $this->refusedWith($upload, $user, 'attached');
    }

    /**
     * Proves the claim is conditional on the row, not on the stale model checked earlier: two requests that both passed
     * verify() cannot both attach the same upload. A real parallel run is not simulated; the second attach runs after
     * the first has committed, which is the state a blocked UPDATE sees on MySQL.
     */
    public function test_a_stale_verified_upload_cannot_be_attached_a_second_time(): void
    {
        $user = User::factory()->create();
        $upload = $this->stored($user, $this->png());
        $service = app(MediaUploadService::class);
        $first = Ad::factory()->create(['user_id' => $user->id, 'category_id' => $this->category->id]);
        $second = Ad::factory()->create(['user_id' => $user->id, 'category_id' => $this->category->id]);

        $verifiedByBoth = $service->verify($user, $this->category, [$upload->id]);
        $service->attach($verifiedByBoth, adId: $first->id);

        try {
            $service->attach($verifiedByBoth, adId: $second->id);
            $this->fail('The upload was attached twice.');
        } catch (ApiException $exception) {
            $this->assertSame('media.invalid_upload', $exception->errorCode->value);
            $this->assertSame([$upload->id => 'attached'], $exception->errors['uploads']);
        }

        $this->assertSame($first->id, $upload->fresh()->ad_id);
    }

    public function test_t_c_e3_01_10_upload_of_another_user_or_already_attached_is_refused(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $foreign = $this->stored($owner, $this->png());
        $used = $this->stored($owner, $this->png(), ['attached_at' => now(), 'ad_id' => Ad::factory()->create(['user_id' => $owner->id])->id]);

        $this->refusedWith($foreign, $other, 'unknown');
        $this->assertTrue(Storage::disk('media')->exists($foreign->path), "another user's file is never deleted");
        $this->assertModelExists($foreign);

        $this->refusedWith($used, $owner, 'attached');
        $this->assertTrue(Storage::disk('media')->exists($used->path), 'a file in use is never deleted');

        try {
            app(MediaUploadService::class)->verify($owner, $this->category, [999999]);
            $this->fail('An unknown id was accepted.');
        } catch (ApiException $exception) {
            $this->assertSame([999999 => 'unknown'], $exception->errors['uploads']);
        }
    }

    public function test_t_c_e3_01_11_missing_oversized_or_wrong_bytes_upload_is_refused_and_deleted(): void
    {
        $user = User::factory()->create();

        $missing = $this->stored($user, null);
        $this->refusedWith($missing, $user, 'missing');
        $this->assertModelMissing($missing);

        $oversized = $this->stored($user, $this->png(1024 * 1024));
        $this->refusedWith($oversized, $user, 'too_large');
        $this->assertFalse(Storage::disk('media')->exists($oversized->path));
        $this->assertModelMissing($oversized);

        $fake = $this->stored($user, 'plain text pretending to be a picture', ['declared_mime' => 'image/png']);
        $this->refusedWith($fake, $user, 'wrong_format');
        $this->assertFalse(Storage::disk('media')->exists($fake->path));

        $gif = $this->stored($user, "GIF89a\x01\x00\x01\x00\x00\x00\x00;");
        $this->refusedWith($gif, $user, 'wrong_format');

        $empty = $this->stored($user, '');
        $this->refusedWith($empty, $user, 'wrong_format');
    }

    public function test_the_type_is_read_from_the_bytes_for_the_field_the_upload_was_planned_for(): void
    {
        $user = User::factory()->create();
        $field = $this->videoField;
        $video = $this->stored($user, $this->mp4(), ['kind' => 'video', 'declared_mime' => 'video/mp4', 'category_field_id' => $field->id]);
        $imageInVideoField = $this->stored($user, $this->png(), ['kind' => 'video', 'declared_mime' => 'video/mp4', 'category_field_id' => $field->id]);

        $this->assertCount(1, app(MediaUploadService::class)->verify($user, $this->category, [$video->id]));
        $this->refusedWith($imageInVideoField, $user, 'wrong_format');
    }
}
