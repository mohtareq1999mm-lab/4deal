<?php

namespace Tests\Feature\Support;

use App\Support\Api\ApiException;
use App\Support\Api\ApiResponse;
use App\Support\Api\ErrorCode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiEnvelopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('api')->prefix('api/v1')->group(function (): void {
            Route::get('t/ok', fn () => ApiResponse::success(['a' => 1], message: 'done'));
            Route::get('t/empty', fn () => ApiResponse::message('logged_out'));
            Route::get('t/page', function (Request $request) {
                $perPage = ApiResponse::perPage($request);

                return ApiResponse::paginated(new LengthAwarePaginator(['x', 'y'], 250, $perPage, 2));
            });
            Route::get('t/date', fn () => ApiResponse::success([
                'at' => Carbon::parse('2026-12-03 11:57:00', 'Africa/Cairo'),
            ]));
            Route::get('t/validate', fn (Request $request) => $request->validate(['name' => 'required']));
            Route::get('t/401', fn () => throw new AuthenticationException);
            Route::get('t/403', fn () => throw new AuthorizationException);
            Route::get('t/500', fn () => throw new \RuntimeException('secret detail'));
            Route::get('t/domain', fn () => throw new ApiException(ErrorCode::ArabicRequired, ['title' => ['x']]));
            Route::get('t/throttled', fn () => 'ok')->middleware('throttle:1,1');
            Route::get('t/ip', fn (Request $request) => ApiResponse::success(['ip' => $request->ip()]));
            Route::get('t/ctx', fn () => ApiResponse::success(['id' => Context::get('request_id')]));
        });
    }

    public function test_unknown_url_returns_error_envelope_in_arabic_by_default(): void
    {
        // The test client sends 'en-us' by default; an empty header is the real "no preference" case.
        $response = $this->getJson('/api/v1/nope', ['Accept-Language' => ''])->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'http.not_found')
            ->assertJsonPath('message', 'المورد غير موجود.');

        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $response->json('request_id'));
        $this->assertSame($response->json('request_id'), $response->headers->get('X-Request-Id'));
        $this->assertStringContainsString('"errors":{}', $response->getContent());
    }

    public function test_t_c_e1_07_06_error_message_follows_accept_language(): void
    {
        $this->getJson('/api/v1/nope', ['Accept-Language' => 'en'])
            ->assertJsonPath('code', 'http.not_found')
            ->assertJsonPath('message', 'The resource was not found.');
    }

    public function test_t_c_e1_07_07_unknown_language_becomes_arabic(): void
    {
        $this->getJson('/api/v1/nope', ['Accept-Language' => 'fr'])
            ->assertJsonPath('message', 'المورد غير موجود.');
    }

    public function test_accept_language_is_parsed_by_quality_and_primary_subtag(): void
    {
        $english = 'The resource was not found.';
        $arabic = 'المورد غير موجود.';

        foreach (['en-US,en;q=0.9' => $english, 'EN-gb' => $english, 'fr,en;q=0.5' => $english, 'ar-EG,en;q=0.5' => $arabic, 'en;q=0.4,ar;q=0.9' => $arabic, 'fr' => $arabic] as $header => $message) {
            $this->getJson('/api/v1/nope', ['Accept-Language' => $header])->assertJsonPath('message', $message);
        }
    }

    public function test_incoming_request_id_is_ignored(): void
    {
        $response = $this->getJson('/api/v1/t/ok', ['X-Request-Id' => 'client-chosen']);

        $this->assertNotSame('client-chosen', $response->headers->get('X-Request-Id'));
        $response->assertJsonPath('request_id', $response->headers->get('X-Request-Id'));
    }

    public function test_request_id_is_in_context_for_logs_and_queued_jobs(): void
    {
        $response = $this->getJson('/api/v1/t/ctx');

        $response->assertJsonPath('data.id', $response->headers->get('X-Request-Id'));
    }

    public function test_success_envelope_has_data_message_and_request_id(): void
    {
        $this->getJson('/api/v1/t/ok')->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.a', 1)
            ->assertJsonPath('message', 'done')
            ->assertJsonStructure(['request_id']);
    }

    public function test_message_response_is_200_with_translated_message(): void
    {
        $this->getJson('/api/v1/t/empty', ['Accept-Language' => 'ar'])->assertOk()->assertJsonPath('data', null)->assertJsonPath('message', 'تم تسجيل الخروج.')->assertHeader('X-Request-Id');
        $this->getJson('/api/v1/t/empty', ['Accept-Language' => 'en'])->assertOk()->assertJsonPath('message', 'Signed out.');
    }

    public function test_pagination_meta_and_per_page_capped_at_100(): void
    {
        $this->getJson('/api/v1/t/page?per_page=500')->assertOk()
            ->assertJsonPath('data', ['x', 'y'])
            ->assertJsonPath('meta.page', 2)
            ->assertJsonPath('meta.per_page', 100)
            ->assertJsonPath('meta.total', 250);
    }

    public function test_dates_are_utc_iso_8601(): void
    {
        $this->getJson('/api/v1/t/date')->assertJsonPath('data.at', '2026-12-03T09:57:00Z');
    }

    public function test_validation_error_envelope(): void
    {
        $this->getJson('/api/v1/t/validate')->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'validation.failed')
            ->assertJsonStructure(['errors' => ['name'], 'request_id']);
    }

    public function test_401_and_403_envelopes(): void
    {
        $this->getJson('/api/v1/t/401')->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
        $this->getJson('/api/v1/t/403')->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    }

    public function test_405_envelope(): void
    {
        $this->postJson('/api/v1/t/ok')->assertStatus(405)->assertJsonPath('code', 'http.method_not_allowed');
    }

    public function test_429_envelope_has_retry_after_in_meta(): void
    {
        $this->getJson('/api/v1/t/throttled')->assertOk();

        $response = $this->getJson('/api/v1/t/throttled')->assertStatus(429)
            ->assertJsonPath('code', 'http.too_many_requests');

        $this->assertIsInt($response->json('meta.retry_after'));
    }

    public function test_500_envelope_hides_internal_details(): void
    {
        $response = $this->getJson('/api/v1/t/500')->assertStatus(500)->assertJsonPath('code', 'server.error');

        $this->assertStringNotContainsString('secret detail', $response->getContent());
    }

    public function test_domain_exception_uses_its_code_status_and_errors(): void
    {
        $this->getJson('/api/v1/t/domain')->assertStatus(422)
            ->assertJsonPath('code', 'validation.arabic_required')
            ->assertJsonPath('errors.title', ['x']);
    }

    public function test_client_ip_is_taken_from_trusted_proxy(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->getJson('/api/v1/t/ip', ['X-Forwarded-For' => '203.0.113.9'])
            ->assertJsonPath('data.ip', '203.0.113.9');
    }

    public function test_cors_allows_only_frontend_origin_with_credentials(): void
    {
        $this->options('/api/v1/t/ok', [], [], [
            'HTTP_ORIGIN' => 'https://app.4deal.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ])->assertHeader('Access-Control-Allow-Origin', 'https://app.4deal.test')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_cors_refuses_other_origins(): void
    {
        $this->options('/api/v1/t/ok', [], [], [
            'HTTP_ORIGIN' => 'https://evil.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ])->assertHeader('Access-Control-Allow-Origin', 'https://app.4deal.test');
    }
}
