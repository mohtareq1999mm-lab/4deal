<?php

namespace Tests\Feature\Ads;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use Modules\Ads\Models\MediaUpload;
use Modules\Ads\Services\MediaUploadService;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Services\CategoryFieldValidator;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Subscriptions\Models\Subscription;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * TC-E3-01-08, 09, 12, 14: the presigned upload request, and the whole flow (URL, real PUT, verify, cleanup) on the
 * local `media` disk.
 */
class PresignedUploadsTest extends TestCase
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
        CategoryField::factory()->for($main)->ofType('images')->system()->create(['settings' => ['max_files' => 2, 'max_size_mb' => 1]]);
        $this->videoField = CategoryField::factory()->for($this->category)->ofType('video')->create(['settings' => ['mode' => 'both', 'max_files' => 0]]);
    }

    private function signIn(?User $user = null): User
    {
        $user ??= User::factory()->create(['status' => UserStatus::Active]);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken(JWTAuth::fromUser($user));

        return $user;
    }

    /**
     * @param  list<array<string, mixed>>  $files
     * @param  array<string, mixed>  $extra
     */
    private function request(array $files, array $extra = []): TestResponse
    {
        return $this->postJson('/api/v1/ads/uploads', $extra + ['category_id' => $this->category->id, 'files' => $files]);
    }

    private function png(): string
    {
        $canvas = imagecreatetruecolor(8, 8);
        ob_start();
        imagepng($canvas);

        return (string) ob_get_clean();
    }

    public function test_t_c_e3_01_08_upload_request_returns_presigned_urls_within_limits(): void
    {
        $user = $this->signIn();

        $response = $this->request([['kind' => 'image', 'size' => 2000, 'mime' => 'image/png'], ['kind' => 'image', 'size' => 5000, 'mime' => 'image/jpeg']])->assertOk()
            ->assertJsonCount(2, 'data.uploads');

        $uploads = MediaUpload::query()->orderBy('id')->get();
        $this->assertCount(2, $uploads);

        foreach ($uploads as $index => $upload) {
            $this->assertSame($user->id, $upload->user_id);
            $this->assertMatchesRegularExpression('~^uploads/'.$user->id.'/[0-9a-f-]{36}\.(png|jpg)$~', $upload->path);
            $this->assertNull($upload->category_field_id);
            $this->assertNull($upload->attached_at);
            $this->assertEqualsWithDelta(now()->addMinutes(10)->timestamp, $upload->expires_at->timestamp, 5);
            $response->assertJsonPath("data.uploads.$index.upload_id", $upload->id)
                ->assertJsonPath("data.uploads.$index.method", 'PUT');
            $this->assertStringContainsString($upload->path, $response->json("data.uploads.$index.url"));
            $this->assertIsArray($response->json("data.uploads.$index.headers"));
        }

        $this->assertSame(['png', 'jpg'], $uploads->map(fn (MediaUpload $upload) => pathinfo($upload->path, PATHINFO_EXTENSION))->all());
    }

    public function test_upload_plan_for_a_paid_ad_uses_the_subscription_image_limit_of_the_next_place(): void
    {
        $user = $this->signIn();
        $subscription = Subscription::factory()->active()->create(['user_id' => $user->id, 'ads_count' => 2, 'max_images_per_ad' => 1]);
        $image = ['kind' => 'image', 'size' => 1000, 'mime' => 'image/png'];

        $this->request([$image, $image])->assertOk();
        $this->request([$image, $image], ['subscription_id' => $subscription->id])->assertStatus(422)->assertJsonStructure(['errors' => ['files']]);
        $this->request([$image], ['subscription_id' => $subscription->id])->assertOk();
        $this->request([$image], ['subscription_id' => Subscription::factory()->active()->create()->id])->assertNotFound();
    }

    public function test_t_c_e3_01_09_upload_request_over_count_size_or_format_is_refused(): void
    {
        $this->signIn();
        $image = ['kind' => 'image', 'size' => 1000, 'mime' => 'image/png'];

        $this->request([$image, $image, $image])->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonStructure(['errors' => ['files']]);
        $this->request([[...$image, 'size' => 1024 * 1024 + 1]])->assertStatus(422)->assertJsonStructure(['errors' => ['files.0.size']]);
        $this->request([[...$image, 'mime' => 'image/gif']])->assertStatus(422)->assertJsonStructure(['errors' => ['files.0.mime']]);
        $this->request([])->assertStatus(422);
        $this->request([$image], ['category_id' => 999999])->assertStatus(422);
        $this->request([$image], ['field_id' => 999999])->assertStatus(422)->assertJsonStructure(['errors' => ['field_id']]);
        $this->assertSame(0, MediaUpload::query()->count(), 'a refused request creates nothing');
    }

    public function test_t_c_e3_01_12_video_limit_zero_blocks_uploads_and_youtube_links(): void
    {
        $this->signIn();
        $video = ['kind' => 'video', 'size' => 1000, 'mime' => 'video/mp4'];

        $this->request([$video], ['field_id' => $this->videoField->id])->assertStatus(422)->assertJsonStructure(['errors' => ['files']]);

        $link = app(CategoryFieldValidator::class)->rules($this->category);
        $attribute = 'values.'.$this->videoField->id;
        $this->assertFalse(Validator::make(['values' => [$this->videoField->id => ['https://youtu.be/dQw4w9WgXcQ']]], [$attribute => $link[$attribute], "$attribute.*" => $link["$attribute.*"]])->passes(), 'a limit of 0 blocks links too');
    }

    public function test_t_c_e3_01_14_upload_endpoint_is_throttled_per_user(): void
    {
        $first = $this->signIn();
        $image = ['kind' => 'image', 'size' => 1000, 'mime' => 'image/png'];

        for ($i = 0; $i < 20; $i++) {
            $this->request([$image])->assertOk();
        }

        $this->request([$image])->assertStatus(429)->assertJsonPath('code', 'http.too_many_requests');

        $this->signIn();
        $this->request([$image])->assertOk();
        $this->assertNotSame($first->id, MediaUpload::query()->latest('id')->value('user_id'));
    }

    public function test_the_endpoint_needs_a_signed_in_user(): void
    {
        $this->request([['kind' => 'image', 'size' => 1000, 'mime' => 'image/png']])->assertStatus(401);
    }

    public function test_whole_flow_on_the_local_media_disk_upload_url_real_put_verify_cleanup(): void
    {
        $root = sys_get_temp_dir().'/media-flow-'.uniqid();
        mkdir($root);
        config(['filesystems.disks.media' => ['driver' => 'local', 'root' => $root, 'url' => 'http://localhost/storage', 'visibility' => 'public', 'serve' => true, 'throw' => false]]);
        Storage::forgetDisk('media');

        $user = $this->signIn();
        $bytes = $this->png();
        $issued = $this->request([['kind' => 'image', 'size' => strlen($bytes), 'mime' => 'image/png']])->assertOk()->json('data.uploads.0');

        $this->assertFalse(Storage::disk('media')->exists(MediaUpload::query()->findOrFail($issued['upload_id'])->path), 'nothing stored before the PUT');

        $this->app['auth']->forgetGuards();
        $this->withHeaders($issued['headers'])->call('PUT', $issued['url'], [], [], [], [], $bytes)->assertNoContent();

        $upload = MediaUpload::query()->findOrFail($issued['upload_id']);
        $this->assertSame($bytes, Storage::disk('media')->get($upload->path));

        $verified = app(MediaUploadService::class)->verify($user, $this->category, [$upload->id]);
        $this->assertSame([$upload->id], $verified->pluck('id')->all());

        $this->call('PUT', preg_replace('~signature=[^&]+~', 'signature=bad', $issued['url']), [], [], [], [], $bytes)->assertForbidden();

        $upload->forceFill(['created_at' => now()->subHours(25)])->save();
        $this->artisan('ads:clean-media')->assertSuccessful();
        $this->assertFalse(Storage::disk('media')->exists($upload->path));
        $this->assertModelMissing($upload);

        (new Filesystem)->deleteDirectory($root);
    }
}
