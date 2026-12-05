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

    public function test_t_c_e1_22_01_docs_json_lists_every_api_v1_route(): void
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

    public function test_t_c_e1_22_02_every_api_v1_route_has_a_documentation_summary(): void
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

    public function test_t_c_e1_22_03_every_api_v1_route_has_a_module_tag_and_a_response(): void
    {
        foreach ($this->document()['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                $this->assertNotEmpty($operation['tags'] ?? [], "$method $path has no module tag");
                $this->assertNotEmpty($operation['responses'] ?? [], "$method $path has no response");
            }
        }
    }

    public function test_t_c_e1_22_04_envelope_and_error_codes_are_documented(): void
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

    public function test_t_c_e1_22_05_security_header_and_cookie_are_documented(): void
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

    public function test_t_c_e1_22_06_docs_ui_page_opens_outside_production(): void
    {
        $this->get('/docs/api')->assertOk();
    }
}
