<?php

namespace Tests\System;

use App\Support\Api\ErrorCode;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiDocumentationTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function document(): array
    {
        return $this->getJson('/docs/api.json')->assertOk()->json();
    }

    /**
     * @return list<string> "get /admin/roles/{role}" style keys, as OpenAPI lists them.
     */
    private function routeKeys(): array
    {
        $keys = [];

        /** @var LaravelRoute $route */
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }

            foreach ($route->methods() as $method) {
                if ($method !== 'HEAD') {
                    $keys[] = strtolower($method).' '.substr($route->uri(), strlen('api/v1'));
                }
            }
        }

        sort($keys);

        return $keys;
    }

    public function test_docs_json_lists_every_api_v1_route(): void
    {
        $documented = [];

        foreach ($this->document()['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $documented[] = $method.' '.$path;
            }
        }

        sort($documented);

        $this->assertGreaterThan(40, count($documented));
        $this->assertSame($this->routeKeys(), $documented);
    }

    public function test_every_api_v1_route_has_a_documentation_summary(): void
    {
        $missing = [];

        foreach ($this->document()['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                if (trim($operation['summary'] ?? '') === '') {
                    $missing[] = "$method $path";
                }
            }
        }

        $this->assertSame([], $missing, 'API routes without a PHPDoc summary on the controller method.');
    }

    public function test_every_api_v1_route_has_a_module_tag_and_a_response(): void
    {
        foreach ($this->document()['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                $this->assertNotEmpty($operation['tags'] ?? [], "$method $path has no module tag");
                $this->assertNotEmpty($operation['responses'] ?? [], "$method $path has no response");
            }
        }
    }

    /**
     * Epic 2 operations: every Catalog and Locations route plus the account area route, keyed "put /me/area".
     *
     * @return array<string, array<string, mixed>>
     */
    private function epicTwoOperations(): array
    {
        $operations = [];

        foreach ($this->document()['paths'] as $path => $methods) {
            foreach ($methods as $method => $operation) {
                if (array_intersect($operation['tags'] ?? [], ['Catalog', 'Locations']) !== [] || "$method $path" === 'put /me/area') {
                    $operations["$method $path"] = $operation;
                }
            }
        }

        return $operations;
    }

    public function test_every_epic_2_route_has_summary_description_tag_permission_tests_and_a_success_example(): void
    {
        $operations = $this->epicTwoOperations();

        $this->assertCount(32, $operations, 'Epic 2 added 32 operations: update this number when one is added or removed.');

        foreach ($operations as $key => $operation) {
            $this->assertNotSame('', trim($operation['summary'] ?? ''), "$key has no summary");
            $this->assertNotEmpty($operation['tags'] ?? [], "$key has no tag");
            $this->assertStringContainsString('**Permission:**', $operation['description'] ?? '', "$key does not state its permission");
            $this->assertMatchesRegularExpression('/\*\*Tests:\*\* TC-E2-\d\d-\d\d/', $operation['description'] ?? '', "$key does not list its covering test cases");

            $success = collect($operation['responses'])->filter(fn ($response, $status) => str_starts_with((string) $status, '2'));
            $this->assertCount(1, $success, "$key must document exactly one success response");
            $this->assertNotContains('204', array_map('strval', array_keys($operation['responses'])), "$key documents a 204");

            $response = $success->first();
            $this->assertNotSame('', trim($response['description'] ?? ''), "$key success response has no description");
            $envelope = $response['content']['application/json']['schema'] ?? [];
            $this->assertSame(true, $envelope['examples'][0]['success'] ?? null, "$key success response has no example");
        }
    }

    public function test_epic_2_write_routes_document_their_request_body_and_path_parameters(): void
    {
        foreach ($this->epicTwoOperations() as $key => $operation) {
            [$method, $path] = explode(' ', $key);
            $bodyless = ['get', 'delete'];
            $hides = str_ends_with($path, '/hide') || str_ends_with($path, '/show');

            if (! in_array($method, $bodyless, true) && ! $hides) {
                $this->assertArrayHasKey('requestBody', $operation, "$key has no request body");
            }

            preg_match_all('/\{(\w+)\}/', $path, $placeholders);
            $named = collect($operation['parameters'] ?? [])->where('in', 'path')->pluck('name')->all();

            $this->assertSame($placeholders[1], $named, "$key path parameters are not documented");
        }
    }

    public function test_epic_2_routes_document_the_error_codes_their_business_rules_can_return(): void
    {
        $document = $this->document();
        $codesOf = fn (string $key): string => collect($document['paths'][explode(' ', $key)[1]][explode(' ', $key)[0]]['responses'])
            ->filter(fn ($response, $status) => (int) $status >= 400)
            ->pluck('description')
            ->implode("\n");

        $expected = [
            'post /admin/categories' => ['validation.arabic_required', 'catalog.max_depth_exceeded', 'catalog.category_has_ads'],
            'patch /admin/categories/{category}' => ['validation.arabic_required'],
            'post /admin/categories/{category}/move' => ['catalog.invalid_parent', 'catalog.category_has_ads', 'catalog.max_depth_exceeded', 'catalog.label_taken'],
            'delete /admin/categories/{category}' => ['catalog.category_has_children', 'catalog.category_has_ads'],
            'post /admin/categories/{category}/fields' => ['catalog.field_not_filterable', 'catalog.label_taken', 'validation.arabic_required'],
            'patch /admin/category-fields/{field}' => ['catalog.field_not_filterable', 'catalog.label_taken'],
            'post /admin/category-fields/{field}/hide' => ['catalog.system_field'],
            'post /admin/category-fields/{field}/show' => ['catalog.label_taken'],
            'get /categories/{category}/form' => ['http.not_found'],
            'post /admin/locations' => ['locations.invalid_parent', 'validation.arabic_required'],
            'delete /admin/locations/{location}' => ['locations.in_use'],
            'put /me/area' => ['locations.must_be_area'],
            'put /admin/categories/reorder' => ['validation.failed'],
            'get /admin/categories' => ['auth.forbidden'],
        ];

        foreach ($expected as $key => $codes) {
            foreach ($codes as $code) {
                $this->assertStringContainsString($code, $codesOf($key), "$key does not document $code");
            }
        }
    }

    public function test_every_epic_3_route_has_summary_permission_tests_and_error_codes(): void
    {
        $operations = [];

        foreach ($this->document()['paths'] as $path => $methods) {
            foreach ($methods as $method => $operation) {
                if (in_array('Ads', $operation['tags'] ?? [], true)) {
                    $operations["$method $path"] = $operation;
                }
            }
        }

        $this->assertCount(37, $operations, 'Epic 3 added 24 operations, Epic 4 added move-to-subscription and the home page switch, Epic 7 added the ad search, Epic 8 added the Admin queue control (4) and the home placements (6): update this number when one is added or removed.');

        foreach ($operations as $key => $operation) {
            $this->assertNotSame('', trim($operation['summary'] ?? ''), "$key has no summary");
            $this->assertStringContainsString('**Permission:**', $operation['description'] ?? '', "$key does not state its permission");
            $this->assertMatchesRegularExpression('/\*\*Tests:\*\* TC-E\d+-\d\d-\d\d/', $operation['description'] ?? '', "$key does not list its covering test cases");
            $this->assertStringContainsString('**Errors', $operation['description'] ?? '', "$key has no error list");
        }
    }

    public function test_envelope_and_error_codes_are_documented(): void
    {
        $document = $this->document();

        $this->assertSame(
            array_map(fn (ErrorCode $code) => $code->value, ErrorCode::cases()),
            $document['components']['schemas']['ErrorCode']['enum'],
        );
        $this->assertSame(['success', 'code', 'message', 'errors', 'request_id'], $document['components']['schemas']['ApiError']['required']);

        $login = $document['paths']['/auth/login']['post'];
        $this->assertSame(['success', 'data', 'request_id'], $login['responses']['200']['content']['application/json']['schema']['required']);
        $this->assertArrayHasKey('422', $login['responses']);
    }

    public function test_security_header_and_cookie_are_documented(): void
    {
        $document = $this->document();

        $this->assertSame('bearer', $document['components']['securitySchemes']['http']['scheme']);
        $this->assertSame('JWT', $document['components']['securitySchemes']['http']['bearerFormat']);
        $this->assertSame('cookie', $document['components']['securitySchemes']['refreshCookie']['in']);
        $this->assertSame([], $document['paths']['/auth/login']['post']['security']);
        $this->assertSame([['refreshCookie' => []]], $document['paths']['/auth/refresh']['post']['security']);

        $parameters = collect($document['paths']['/auth/login']['post']['parameters'])->pluck('name');
        $this->assertContains('Accept-Language', $parameters);
    }

    public function test_docs_ui_page_opens_outside_production(): void
    {
        $page = $this->get('/docs/api')->assertOk()->assertSee('Scalar.createApiReference', false);

        $this->assertStringContainsString('/docs/api.json', str_replace('\/', '/', $page->getContent()));
    }

    public function test_docs_page_and_spec_need_an_admin_with_docs_view_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/docs/api')->assertStatus(401)->assertJsonPath('code', 'auth.unauthenticated');
        $this->getJson('/docs/api.json')->assertStatus(401);
    }
}
