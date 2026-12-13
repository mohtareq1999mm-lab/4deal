<?php

namespace Tests\System;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Models\Admin;
use Modules\Catalog\Services\CategoryTree;
use Modules\Catalog\Support\CatalogDocExamples;
use Modules\Identity\Models\User;
use Modules\Locations\Services\LocationTree;
use Modules\Locations\Support\LocationDocExamples;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * The response examples shown in the API reference for Epic 2 must keep the keys the real API returns, so a changed
 * Resource or tree cannot leave a stale example behind. Only the shape (keys, nested) is compared, never the values.
 */
class Epic2ApiExamplesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        $this->artisan('permissions:sync')->assertSuccessful();
        app(CategoryTree::class)->forget();
        app(LocationTree::class)->forget();
    }

    private function asSuperAdmin(): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser(Admin::factory()->create()->assignRole('super-admin')));
    }

    /**
     * Keys of a value, nested; a list is described by its first item. `settings` is free-form per field type, so its keys are not compared.
     *
     * @return array<string, mixed>|null
     */
    private function shape(mixed $value): ?array
    {
        if (! is_array($value) || $value === []) {
            return null;
        }

        if (array_is_list($value)) {
            return ['*' => $this->shape($value[0])];
        }

        ksort($value);

        foreach ($value as $key => $item) {
            $value[$key] = $key === 'settings' ? null : $this->shape($item);
        }

        return $value;
    }

    private function assertSameShape(mixed $example, TestResponse $response, string $path = 'data'): void
    {
        $this->assertSame($this->shape($example), $this->shape($response->json($path)), 'The documented example no longer matches the real response of '.$response->baseResponse->headers->get('X-Request-Id'));
    }

    public function test_catalog_examples_match_the_real_responses(): void
    {
        $admin = $this->asSuperAdmin();
        $image = fn () => UploadedFile::fake()->image('category.png');

        $main = $admin->post('/api/v1/admin/categories', ['name' => ['ar' => 'إلكترونيات', 'en' => 'Electronics'], 'image' => $image()], ['Accept' => 'application/json'])->assertCreated();
        $this->assertSameShape(CatalogDocExamples::CATEGORY, $main);
        $mainId = $main->json('data.id');

        $child = $admin->post('/api/v1/admin/categories', ['name' => ['ar' => 'هواتف ذكية', 'en' => 'Smartphones'], 'parent_id' => $mainId, 'image' => $image()], ['Accept' => 'application/json'])->assertCreated();
        $childId = $child->json('data.id');

        $choice = $admin->postJson("/api/v1/admin/categories/$mainId/fields", ['field_type' => 'single_choice', 'label' => ['ar' => 'الحالة', 'en' => 'Condition'], 'is_required' => true, 'is_filterable' => true])->assertCreated();
        $this->assertSameShape(CatalogDocExamples::FIELD, $choice);
        $option = $admin->postJson('/api/v1/admin/category-fields/'.$choice->json('data.id').'/options', ['name' => ['ar' => 'جديد', 'en' => 'New']])->assertCreated();
        $this->assertSameShape(CatalogDocExamples::OPTION, $option);

        $number = $admin->postJson("/api/v1/admin/categories/$childId/fields", ['field_type' => 'number', 'label' => ['ar' => 'سنة الصنع'], 'settings' => ['min' => 1990, 'max' => 2026, 'decimals' => 0]])->assertCreated();
        $this->assertSameShape(CatalogDocExamples::FIELD, $number);

        $this->assertSameShape(CatalogDocExamples::CATEGORY, $admin->postJson("/api/v1/admin/categories/$childId/hide")->assertOk());
        $this->assertSameShape(CatalogDocExamples::CATEGORY, $admin->postJson("/api/v1/admin/categories/$childId/show")->assertOk());
        $this->assertSameShape(CatalogDocExamples::CATEGORY_TREE, $admin->getJson('/api/v1/admin/categories')->assertOk());
        $this->assertSameShape(CatalogDocExamples::PUBLIC_CATEGORY_TREE, $this->getJson('/api/v1/categories')->assertOk());
        $this->assertSameShape(CatalogDocExamples::ADMIN_FIELDS[0], $admin->getJson("/api/v1/admin/categories/$childId/fields")->assertOk(), 'data.0');
        $this->assertSameShape(CatalogDocExamples::FIELD_TYPES[1], $admin->getJson('/api/v1/admin/field-types')->assertOk(), 'data.1');

        $form = $this->getJson("/api/v1/categories/$childId/form")->assertOk();
        $this->assertSame($this->shape(array_diff_key(CatalogDocExamples::FORM, ['fields' => 0])), $this->shape(array_diff_key($form->json('data'), ['fields' => 0])));
        $byType = array_column($form->json('data.fields'), null, 'field_type');
        $this->assertSame($this->shape(CatalogDocExamples::FORM['fields'][0]), $this->shape($byType['single_choice']));
        $this->assertSame($this->shape(CatalogDocExamples::FORM['fields'][1]), $this->shape($byType['number']));

        $this->assertSame(['success', 'data', 'message', 'request_id'], array_keys($admin->putJson('/api/v1/admin/categories/reorder', ['parent_id' => null, 'ids' => [$mainId]])->assertOk()->json()));
        $this->assertSame(array_keys(CatalogDocExamples::CATEGORY_REMOVED), array_keys($admin->deleteJson("/api/v1/admin/categories/$childId")->assertOk()->json()));
    }

    public function test_location_and_area_examples_match_the_real_responses(): void
    {
        $admin = $this->asSuperAdmin();

        $governorate = $admin->postJson('/api/v1/admin/locations', ['name' => ['ar' => 'القاهرة', 'en' => 'Cairo']])->assertCreated();
        $governorateId = $governorate->json('data.id');
        $area = $admin->postJson('/api/v1/admin/locations', ['name' => ['ar' => 'مدينة نصر', 'en' => 'Nasr City'], 'parent_id' => $governorateId])->assertCreated();
        $this->assertSameShape(LocationDocExamples::LOCATION, $area);
        $areaId = $area->json('data.id');

        $this->assertSameShape(LocationDocExamples::LOCATION, $admin->postJson("/api/v1/admin/locations/$areaId/hide")->assertOk());
        $this->assertSameShape(LocationDocExamples::LOCATION_TREE, $admin->getJson('/api/v1/admin/locations')->assertOk());
        $admin->postJson("/api/v1/admin/locations/$areaId/show")->assertOk();
        $this->assertSameShape(LocationDocExamples::PUBLIC_LOCATION_TREE, $this->getJson('/api/v1/locations')->assertOk());
        $this->assertSame(array_keys(LocationDocExamples::LOCATIONS_REORDERED), array_keys($admin->putJson('/api/v1/admin/locations/reorder', ['parent_id' => null, 'ids' => [$governorateId]])->assertOk()->json()));

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $token = JWTAuth::fromUser(User::factory()->create());
        $this->assertSameShape(LocationDocExamples::ACCOUNT, $this->withToken($token)->putJson('/api/v1/me/area', ['area_id' => $areaId])->assertOk());
    }
}
