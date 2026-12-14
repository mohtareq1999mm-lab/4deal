<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StartMoveBatchRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * The leaf category the ads move to. It must accept new ads.
             *
             * @example 15
             */
            'target_category_id' => ['required', 'integer', 'exists:categories,id'],
            /**
             * A selection of ads (1 to 1000). Send this or `source_category_id`, not both.
             *
             * @example [101, 102]
             */
            'ad_ids' => ['required_without:source_category_id', 'prohibits:source_category_id', 'array', 'min:1', 'max:1000'],
            'ad_ids.*' => ['integer', 'min:1'],
            /**
             * Move every ad of this category that is not deleted. The ads are found when the job runs.
             *
             * @example 12
             */
            'source_category_id' => ['required_without:ad_ids', 'prohibits:ad_ids', 'integer', 'exists:categories,id', 'different:target_category_id'],
        ];
    }
}
