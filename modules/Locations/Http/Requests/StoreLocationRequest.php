<?php

namespace Modules\Locations\Http\Requests;

class StoreLocationRequest extends RenameLocationRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + [
            /**
             * Id of the governorate this area belongs to. Null or missing makes a governorate.
             *
             * @example 5
             */
            'parent_id' => ['nullable', 'integer', 'exists:locations,id'],
        ];
    }
}
