<?php

namespace App\Support\Docs;

use App\Support\Api\ErrorCode;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecurityRequirement;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Types\BooleanType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTextNode;

/**
 * Wires Scramble to this API: module tags, bearer JWT and refresh cookie, Accept-Language, the success and error envelope.
 */
class DocsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Scramble::registerExtension(ApiResponseTypeInfer::class);
        Scramble::resolveTagsUsing(fn (RouteInfo $routeInfo) => [$this->moduleOf($routeInfo->className())]);

        // Scramble only builds the spec (/docs/api.json). The page at /docs/api is Scalar (config/scalar.php).
        Scramble::configure()
            ->expose(document: '/docs/api.json')
            ->withOperationTransformers($this->transformOperation(...))
            ->withDocumentTransformers($this->transformDocument(...));
    }

    private function moduleOf(?string $controller): string
    {
        return $controller !== null && preg_match('/^Modules\\\\(\w+)\\\\/', $controller, $match) ? $match[1] : 'General';
    }

    private function transformOperation(Operation $operation, RouteInfo $routeInfo): void
    {
        $route = $routeInfo->route;
        $operation->setAttribute('route', $route);
        $operation->setAttribute('errorCodes', $this->declaredErrorCodes($routeInfo));

        if (! $this->hasMiddleware($route, 'auth')) {
            $operation->security = [];
        }

        if (str_ends_with($route->uri(), '/auth/refresh')) {
            $operation->security = [new SecurityRequirement('refreshCookie')];
        }

        $operation->addParameters([
            (new Parameter('Accept-Language', 'header'))
                ->description('Response language: `ar` (default) or `en`. Error messages and mail follow it.')
                ->setSchema(Schema::fromType((new StringType)->enum(['ar', 'en']))),
        ]);
    }

    /**
     * Error codes named in the controller docblock: `@errors auth.invalid_credentials auth.too_many_attempts`.
     *
     * @return list<string>
     */
    private function declaredErrorCodes(RouteInfo $routeInfo): array
    {
        $codes = [];

        foreach ($routeInfo->phpDoc()->getTagsByName('@errors') as $tag) {
            $text = $tag->value instanceof PhpDocTextNode ? $tag->value->text : (string) $tag->value;

            foreach (preg_split('/[\s,]+/', trim($text)) ?: [] as $code) {
                if (ErrorCode::tryFrom($code) !== null) {
                    $codes[] = $code;
                }
            }
        }

        return $codes;
    }

    private function transformDocument(OpenApi $openApi): void
    {
        $openApi->info->setDescription($this->description());
        $openApi->secure(SecurityScheme::http('bearer', 'JWT')->setDescription('Access token from a sign-in endpoint. Send `Authorization: Bearer <token>`. Admin routes need an Admin token; user routes need a user token.'));
        $openApi->components->addSecurityScheme('refreshCookie', SecurityScheme::apiKey('cookie', 'refresh')->setDescription('HttpOnly `refresh` cookie set by sign-in and rotated by refresh. Path `/api/v1/auth` (users) or the admin path.'));

        $codes = $this->errorCodeSchema();
        $openApi->components->addSchema('ErrorCode', $codes);
        $errorEnvelope = $openApi->components->addSchema('ApiError', Schema::fromType($this->errorEnvelope()));

        foreach ($openApi->paths as $path) {
            foreach ($path->operations as $operation) {
                // A body with required fields is itself required (Scramble leaves it false when the fields come from #[BodyParameter]).
                if ($operation->requestBodyObject !== null && str_contains(json_encode($operation->requestBodyObject) ?: '', '"required":["')) {
                    $operation->requestBodyObject->required();
                }

                $this->documentErrors($operation, $errorEnvelope);
            }
        }
    }

    private function documentErrors(Operation $operation, mixed $errorEnvelope): void
    {
        /** @var Route|null $route */
        $route = $operation->getAttribute('route');

        if ($route === null) {
            return;
        }

        $byStatus = [];
        $add = function (ErrorCode $code) use (&$byStatus): void {
            $byStatus[$code->status()][$code->value] = $code->value.': '.__('errors.'.$code->value, [], 'en');
        };

        foreach ($operation->getAttribute('errorCodes', []) as $code) {
            $add(ErrorCode::from($code));
        }

        $hasInput = $operation->requestBodyObject !== null || collect($operation->parameters)->contains(fn ($parameter) => $parameter instanceof Parameter && $parameter->in !== 'header');

        $this->hasMiddleware($route, 'auth') && $add(ErrorCode::Unauthenticated);
        $this->hasMiddleware($route, 'permission:') && $add(ErrorCode::Forbidden);
        $this->hasMiddleware($route, 'admin.password_changed') && $add(ErrorCode::PasswordChangeRequired);
        $route->parameterNames() !== [] && $add(ErrorCode::NotFound);
        $hasInput && $add(ErrorCode::ValidationFailed);
        $this->isThrottled($route) && $add(ErrorCode::TooManyRequests);

        $operation->responses = array_values(array_filter(
            $operation->responses ?? [],
            fn ($response) => ! ($response instanceof Response) || ! isset($byStatus[$response->code]),
        ));

        foreach ($byStatus as $status => $lines) {
            $operation->addResponse(
                Response::make($status)
                    ->description("Error envelope. Codes:\n\n- ".implode("\n- ", $lines))
                    ->setContent('application/json', $errorEnvelope),
            );
        }
    }

    /**
     * Group middleware (the `api` group throttles every route) only shows after the router resolves it.
     */
    private function isThrottled(Route $route): bool
    {
        $resolved = app('router')->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware());

        return collect($resolved)->contains(fn ($middleware) => is_string($middleware) && Str::startsWith($middleware, ThrottleRequests::class));
    }

    private function hasMiddleware(Route $route, string $prefix): bool
    {
        return collect($route->gatherMiddleware())->contains(fn ($middleware) => is_string($middleware) && Str::startsWith($middleware, $prefix));
    }

    private function errorCodeSchema(): Schema
    {
        $lines = array_map(fn (ErrorCode $code) => "- `{$code->value}`: HTTP {$code->status()}, ".__('errors.'.$code->value, [], 'en'), ErrorCode::cases());

        return Schema::fromType(
            (new StringType)
                ->enum(array_map(fn (ErrorCode $code) => $code->value, ErrorCode::cases()))
                ->setDescription("Stable error codes. Values never change.\n\n".implode("\n", $lines)),
        );
    }

    private function errorEnvelope(): ObjectType
    {
        return (new ObjectType)
            ->addProperty('success', (new BooleanType)->const(false))
            ->addProperty('code', (new StringType)->setDescription('One of the `ErrorCode` values.')->enum(array_map(fn (ErrorCode $code) => $code->value, ErrorCode::cases())))
            ->addProperty('message', (new StringType)->setDescription('Human text in the request language.'))
            ->addProperty('errors', (new ObjectType)->setDescription('Field errors by field name on `validation.failed`; empty otherwise.'))
            ->addProperty('meta', (new ObjectType)->setDescription('Extra detail such as `retry_after`.'))
            ->addProperty('request_id', (new StringType)->setDescription('Same value as the `X-Request-Id` response header.'))
            ->setRequired(['success', 'code', 'message', 'errors', 'request_id']);
    }

    private function description(): string
    {
        return <<<'MD'
Every endpoint lives under `/api/v1` and is grouped by module.

**Success envelope**

```json
{ "success": true, "data": {}, "meta": {}, "message": "optional", "request_id": "uuid" }
```

Lists add `meta.page`, `meta.per_page`, `meta.total`, `meta.last_page`. Answers with nothing to return are `200` with `data: null` and a translated `message` (language from the `Accept-Language` header).

**Error envelope**

```json
{ "success": false, "code": "auth.invalid_credentials", "message": "...", "errors": {}, "request_id": "uuid" }
```

`code` is one of the `ErrorCode` values (see the schema). Codes never change; the message text does.

**Authentication**: bearer JWT in the `Authorization` header. The refresh token travels only in the HttpOnly `refresh` cookie.

**Language**: send `Accept-Language: ar` or `en` (default `ar`).
MD;
    }
}
