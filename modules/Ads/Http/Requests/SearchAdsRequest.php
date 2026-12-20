<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SearchAdsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * The search word or words. Arabic spelling and digits are normalized. Empty: no keyword, the category page order (newest first).
             *
             * @example شقة للايجار
             */
            'q' => ['nullable', 'string', 'max:200'],
            /**
             * Page size, 1 to 100.
             *
             * @example 20
             */
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            /**
             * Only ads in this category or any category below it. 422 when unknown or hidden. Required with `filters`.
             *
             * @example 12
             */
            'category' => ['nullable', 'integer', 'min:1', 'required_with:filters'],
            /**
             * Only ads in this area, or in any area of this governorate. 422 when unknown or hidden.
             *
             * @example 3
             */
            'area' => ['nullable', 'integer', 'min:1'],
            /**
             * Field filters by field id, for the filterable fields of the category: `filters[7][min]=2&filters[7][max]=4` (number, date),
             * `filters[8]=15` or `filters[8][]=15&filters[8][]=16` (choice), `filters[9]=1` (yes or no).
             */
            'filters' => ['nullable', 'array'],
            /**
             * Order of the results. Default: relevance with q, category without. category: Admin-pinned ads, then the paid queue, then free ads, newest first. price_asc and price_desc put ads without a price last.
             * featured: ads under a subscription first. good_reviews: most 4 and 5 star reviews, then higher average rating. Unknown value: 422.
             *
             * @example price_asc
             */
            'sort' => ['nullable', 'string', 'in:relevance,category,newest,price_asc,price_desc,featured,good_reviews'],
            /**
             * @example 1
             */
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
