<?php

namespace App\Support\Api;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Context;

class ApiResponse
{
    public const MAX_PER_PAGE = 100;

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function success(mixed $data = null, array $meta = [], ?string $message = null, int $status = 200): JsonResponse
    {
        $body = ['success' => true, 'data' => $data instanceof JsonResource ? $data->resolve() : $data];

        if ($meta !== []) {
            $body['meta'] = $meta;
        }

        if ($message !== null) {
            $body['message'] = $message;
        }

        return response()->json($body + ['request_id' => Context::get('request_id')], $status);
    }

    /**
     * Success with no data: the translated message (header Accept-Language) is the answer.
     */
    public static function message(string $key): JsonResponse
    {
        return self::success(message: __('messages.'.$key));
    }

    public static function paginated(LengthAwarePaginator $paginator): JsonResponse
    {
        return self::success($paginator->items(), self::pageMeta($paginator));
    }

    /**
     * @return array{page: int, per_page: int, total: int, last_page: int}
     */
    public static function pageMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ];
    }

    public static function perPage(Request $request, int $default = 15): int
    {
        return max(1, min(self::MAX_PER_PAGE, $request->integer('per_page', $default)));
    }

    /**
     * @param  array<string, mixed>  $errors
     * @param  array<string, mixed>  $meta
     */
    public static function error(ErrorCode $code, array $errors = [], array $meta = []): JsonResponse
    {
        $body = [
            'success' => false,
            'code' => $code->value,
            'message' => $code->message(),
            'errors' => (object) $errors,
        ];

        if ($meta !== []) {
            $body['meta'] = $meta;
        }

        $headers = $code->retryAfter() === null ? [] : ['Retry-After' => (string) $code->retryAfter()];

        return response()->json($body + ['request_id' => Context::get('request_id')], $code->status(), $headers);
    }
}
