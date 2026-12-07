<?php

namespace Modules\Locations\Http\Requests;

class StoreLocationRequest extends RenameLocationRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + ['parent_id' => ['nullable', 'integer', 'exists:locations,id']];
    }
}
