<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Support\Arr;

/**
 * The create fields without the category: an edit never changes it (D18).
 */
class EditAdRequest extends CreateAdRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return Arr::except(parent::rules(), ['category_id']) + [
            /**
             * Only for a rejected paid ad whose subscription has ended or is full: resubmit it as a free ad (it takes a free slot and the free rules). Never automatic.
             *
             * @example true
             */
            'as_free' => ['sometimes', 'boolean'],
        ];
    }
}
