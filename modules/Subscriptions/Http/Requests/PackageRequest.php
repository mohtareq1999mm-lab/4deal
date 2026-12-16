<?php

namespace Modules\Subscriptions\Http\Requests;

use App\Support\Validation\ArabicRequired;
use Illuminate\Foundation\Http\FormRequest;

class PackageRequest extends FormRequest
{
    /**
     * The full package. Editing replaces every field: a right or limit left out turns off or clears.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** Names by language. */
            'name' => ['required', 'array'],
            /**
             * Arabic name (required, must contain Arabic letters, up to 100 characters).
             *
             * @example باقة ذهبية
             */
            'name.ar' => [new ArabicRequired, 'max:100'],
            /**
             * English name (optional, up to 100 characters).
             *
             * @example Gold
             */
            'name.en' => ['nullable', 'string', 'max:100'],
            /**
             * Price in whole EGP, at least 1.
             *
             * @example 500
             */
            'price' => ['required', 'integer', 'min:1', 'max:4294967295'],
            /**
             * How many ads the package holds, at least 1.
             *
             * @example 20
             */
            'ads_count' => ['required', 'integer', 'min:1', 'max:65535'],
            /**
             * Length of the period in days, at least 1.
             *
             * @example 30
             */
            'period_days' => ['required', 'integer', 'min:1', 'max:3650'],
            /**
             * Home page places per subscription, from 0 up to `ads_count`. Default 0.
             *
             * @example 3
             */
            'home_page_slots' => ['nullable', 'integer', 'min:0', 'lte:ads_count'],
            /** Every live ad of the subscription shows at the top of its category. Default false. */
            'top_of_category' => ['nullable', 'boolean'],
            /** The subscription's ads show in related ads. Default false. */
            'related_ads' => ['nullable', 'boolean'],
            /** Ids of restricted categories the package unlocks, each covering its subtree. */
            'unlocked_category_ids' => ['nullable', 'array'],
            /**
             * An existing category id.
             *
             * @example 12
             */
            'unlocked_category_ids.*' => ['integer', 'exists:categories,id'],
            /**
             * Most images per ad, 0 to 10. Null falls through to the category field, then the settings.
             *
             * @example 8
             */
            'max_images_per_ad' => ['nullable', 'integer', 'between:0,10'],
            /**
             * Most videos per ad, 0 to 10. Null falls through to the category field, then the settings.
             *
             * @example 1
             */
            'max_videos_per_ad' => ['nullable', 'integer', 'between:0,10'],
            /** Limits for one ad number each; they win over the package default. */
            'ad_limits' => ['nullable', 'array'],
            /**
             * The ad's place in the subscription (1 up to `ads_count`), once per list.
             *
             * @example 1
             */
            'ad_limits.*.ad_number' => ['required', 'integer', 'min:1', 'lte:ads_count', 'distinct'],
            /**
             * Most images for this ad number, 0 to 10, or null to use the package default.
             *
             * @example 10
             */
            'ad_limits.*.max_images_per_ad' => ['nullable', 'integer', 'between:0,10'],
            /**
             * Most videos for this ad number, 0 to 10, or null to use the package default.
             *
             * @example 2
             */
            'ad_limits.*.max_videos_per_ad' => ['nullable', 'integer', 'between:0,10'],
        ];
    }
}
