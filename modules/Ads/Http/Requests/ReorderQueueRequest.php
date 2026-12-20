<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReorderQueueRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Every pinned ad, in the new order.
             *
             * @example [12, 9]
             */
            'pinned' => ['present', 'array'],
            'pinned.*' => ['integer', 'min:1'],
            /**
             * Every ad of the rotating queue (not pinned), in the new order.
             *
             * @example [4, 7, 3]
             */
            'queue' => ['present', 'array'],
            'queue.*' => ['integer', 'min:1'],
        ];
    }
}
