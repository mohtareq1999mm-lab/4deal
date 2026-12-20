<?php

namespace Modules\Reviews\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RejectReviewRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * What the reviewer must change, 10 to 500 characters. The reviewer sees it.
             *
             * @example احذف رقم الهاتف من التعليق
             */
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }
}
