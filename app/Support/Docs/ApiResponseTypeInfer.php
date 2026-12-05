<?php

namespace App\Support\Docs;

use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Infer\Extensions\Event\StaticMethodCallEvent;
use Dedoc\Scramble\Infer\Extensions\StaticMethodReturnTypeExtension;
use Dedoc\Scramble\Support\Type\ArrayItemType_;
use Dedoc\Scramble\Support\Type\ArrayType;
use Dedoc\Scramble\Support\Type\Generic;
use Dedoc\Scramble\Support\Type\IntegerType;
use Dedoc\Scramble\Support\Type\KeyedArrayType;
use Dedoc\Scramble\Support\Type\Literal\LiteralBooleanType;
use Dedoc\Scramble\Support\Type\Literal\LiteralIntegerType;
use Dedoc\Scramble\Support\Type\NullType;
use Dedoc\Scramble\Support\Type\StringType;
use Dedoc\Scramble\Support\Type\Type;
use Illuminate\Http\JsonResponse;

/**
 * Teaches Scramble the success envelope built by ApiResponse: `success`, `data`, optional `meta` and `message`, `request_id`.
 */
class ApiResponseTypeInfer implements StaticMethodReturnTypeExtension
{
    public function shouldHandle(string $name): bool
    {
        return $name === ApiResponse::class;
    }

    public function getStaticMethodReturnType(StaticMethodCallEvent $event): ?Type
    {
        return match ($event->name) {
            'success' => $this->envelope($event->getArg('data', 0, new NullType), $event->getArg('status', 3, new LiteralIntegerType(200))),
            'paginated' => $this->envelope(new ArrayType, new LiteralIntegerType(200), true),
            'noContent' => new Generic(JsonResponse::class, [new NullType, new LiteralIntegerType(204), new ArrayType]),
            default => null,
        };
    }

    private function envelope(Type $data, Type $status, bool $paginated = false): Type
    {
        $meta = new KeyedArrayType(array_map(fn (string $key) => new ArrayItemType_($key, new IntegerType, isOptional: ! $paginated), ['page', 'per_page', 'total', 'last_page']));

        return new Generic(JsonResponse::class, [
            new KeyedArrayType([
                new ArrayItemType_('success', new LiteralBooleanType(true)),
                new ArrayItemType_('data', $data),
                new ArrayItemType_('meta', $meta, isOptional: ! $paginated),
                new ArrayItemType_('message', new StringType, isOptional: true),
                new ArrayItemType_('request_id', new StringType),
            ]),
            $status,
            new ArrayType,
        ]);
    }
}
