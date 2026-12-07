<?php

namespace Tests\System;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Real requests against the documented operations: the status the API answers must be documented,
 * and the documented request and query fields must be the ones the API reads.
 */
class ApiDocumentationAccuracyTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, mixed>|null */
    private ?array $document = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
    }

    /**
     * @return array<string, mixed>
     */
    private function operation(string $method, string $path): array
    {
        $this->document ??= $this->getJson('/docs/api.json')->assertOk()->json();

        return $this->document['paths'][$path][$method];
    }

    private function assertDocumentedStatus(string $method, string $path, int $status): void
    {
        $this->assertArrayHasKey((string) $status, $this->operation($method, $path)['responses'], "$method $path answers $status but does not document it");
    }

    private function asSuperAdmin(): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser(Admin::factory()->create()->assignRole('super-admin')));
    }

    public function test_public_settings_answer_is_documented(): void
    {
        $this->getJson('/api/v1/settings/public')->assertOk()->assertJsonPath('success', true);

        $this->assertDocumentedStatus('get', '/settings/public', 200);
    }

    public function test_list_answers_with_the_documented_status_and_the_documented_paging_fields(): void
    {
        $this->asSuperAdmin()->getJson('/api/v1/admin/roles?page=1&per_page=2')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonStructure(['meta' => ['page', 'per_page', 'total', 'last_page']]);

        $this->assertDocumentedStatus('get', '/admin/roles', 200);

        foreach (['/admin/roles', '/admin/admins', '/admin/audit-logs', '/admin/users'] as $path) {
            $names = collect($this->operation('get', $path)['parameters'])->where('in', 'query')->pluck('name');
            $this->assertContains('page', $names, "$path does not document page");
            $this->assertContains('per_page', $names, "$path does not document per_page");
        }
    }

    public function test_create_answers_201_and_missing_token_answers_401_as_documented(): void
    {
        $this->asSuperAdmin()->postJson('/api/v1/admin/roles', ['name' => 'مشرف التوثيق'])->assertCreated();
        $this->assertDocumentedStatus('post', '/admin/roles', 201);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withoutToken()->getJson('/api/v1/admin/roles')->assertStatus(401)->assertJsonPath('code', 'auth.unauthenticated');
        $this->assertDocumentedStatus('get', '/admin/roles', 401);
    }

    public function test_setting_update_documents_the_value_field_it_requires(): void
    {
        $body = $this->operation('put', '/admin/settings/{key}')['requestBody'];
        $this->assertTrue($body['required'] ?? false);

        $this->asSuperAdmin()->putJson('/api/v1/admin/settings/max_image_size_mb', [])->assertStatus(422)->assertJsonValidationErrors(['value']);
        $this->asSuperAdmin()->putJson('/api/v1/admin/settings/max_image_size_mb', ['value' => 8])->assertOk()->assertJsonPath('data.value', 8);

        $this->assertDocumentedStatus('put', '/admin/settings/{key}', 200);
        $this->assertDocumentedStatus('put', '/admin/settings/{key}', 422);
        $this->assertStringContainsString('"value"', json_encode($body['content']['application/json']['schema']));
    }

    public function test_answers_without_data_are_200_with_a_message(): void
    {
        $this->asSuperAdmin()->postJson('/api/v1/admin/auth/logout')
            ->assertOk()
            ->assertJsonPath('data', null)
            ->assertJsonStructure(['message', 'request_id']);

        $this->assertDocumentedStatus('post', '/admin/auth/logout', 200);
        $this->assertArrayNotHasKey('204', $this->operation('post', '/admin/auth/logout')['responses']);
    }
}
