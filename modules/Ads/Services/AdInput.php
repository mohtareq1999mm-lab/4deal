<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Search\SearchTextNormalizer;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryFieldValidator;
use Modules\Identity\Support\MobileNumber;
use Modules\Locations\Services\LocationRules;

/**
 * The one validator of ad content (architecture finding 4, D31 to D33, D44): create, edit, replace, resubmit,
 * correction and the renew validity check all call `validateFor`, so the rules live in one place.
 */
class AdInput
{
    public function __construct(private CategoryFieldValidator $fields, private LocationRules $locations) {}

    /**
     * Shape rules that need no category. The FormRequest of every write path returns these.
     *
     * @return array<string, list<mixed>>
     */
    public static function commonRules(): array
    {
        return [
            'title' => ['required', 'string', 'min:5', 'max:120'],
            'description' => ['required', 'string', 'max:5000'],
            'price' => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'area_id' => ['required', 'integer', 'min:1'],
            'phone' => ['nullable', 'string', 'regex:'.MobileNumber::PATTERN],
            'whatsapp' => ['nullable', 'string', 'regex:'.MobileNumber::PATTERN],
            'show_phone' => ['required', 'boolean'],
            'show_whatsapp' => ['required', 'boolean'],
            'values' => ['nullable', 'array'],
            'media' => ['nullable', 'array'],
        ];
    }

    /**
     * A price typed with Arabic-Indic or Eastern Arabic digits becomes plain digits (Epic 7 D20); other values stay.
     */
    public static function normalizePrice(mixed $price): mixed
    {
        if (! is_string($price)) {
            return $price;
        }

        $plain = SearchTextNormalizer::normalize(trim($price));

        return ctype_digit($plain) ? (int) $plain : $plain;
    }

    /**
     * Checks the content against the category's current form and returns the clean input: the common fields (numbers
     * in the `+20XXXXXXXXXX` form), `values` (field id to value, media fields included as lists of upload ids or video
     * links) and `gallery` (upload ids). Values of fields that are not in the form are dropped.
     *
     * @param  array<string, mixed>  $input
     * @param  array{images: int|null, videos: int|null}|null  $caps  Media counts of a paid ad (the subscription's limits).
     * @return array{title: string, description: string, price: int|null, area_id: int, phone: string|null, whatsapp: string|null, show_phone: bool, show_whatsapp: bool, values: array<int, mixed>, gallery: list<int>}
     *
     * @throws ValidationException
     * @throws ApiException
     */
    public function validateFor(Category $category, array $input, ?array $caps = null): array
    {
        foreach (['phone', 'whatsapp'] as $key) {
            $number = $input[$key] ?? null;
            $input[$key] = is_string($number) && trim($number) !== '' ? (MobileNumber::normalize($number) ?? $number) : null;
        }

        $input['price'] = self::normalizePrice($input['price'] ?? null);
        $input['values'] = (array) ($input['values'] ?? []) + (array) ($input['media'] ?? []);
        $validator = Validator::make($input, Arr::except(self::commonRules(), ['values', 'media']) + $this->fields->rules($category, $caps) + $this->fields->galleryRules($category, caps: $caps));
        $validator->after(function ($validator) use ($category, $input): void {
            foreach ($this->fields->missingRequired($category, $input['values']) as $fieldId) {
                if (! $validator->errors()->has("values.$fieldId")) {
                    $validator->errors()->add("values.$fieldId", __('validation.required', ['attribute' => 'value']));
                }
            }
        });
        $clean = $validator->validate();

        $this->locations->assertArea($clean['area_id']);

        if (! (($clean['phone'] ?? null) && $clean['show_phone']) && ! (($clean['whatsapp'] ?? null) && $clean['show_whatsapp'])) {
            throw new ApiException(ErrorCode::AdsContactRequired, ['phone' => [ErrorCode::AdsContactRequired->message()]]);
        }

        return [
            'title' => $clean['title'],
            'description' => $clean['description'],
            'price' => $clean['price'] ?? null,
            'area_id' => $clean['area_id'],
            'phone' => $clean['phone'] ?? null,
            'whatsapp' => $clean['whatsapp'] ?? null,
            'show_phone' => (bool) $clean['show_phone'],
            'show_whatsapp' => (bool) $clean['show_whatsapp'],
            'values' => $clean['values'] ?? [],
            'gallery' => array_values($clean['gallery'] ?? []),
        ];
    }
}
