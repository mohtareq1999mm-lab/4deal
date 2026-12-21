<?php

namespace Modules\Reviews\Http\Requests;

class BulkRejectReviewRequest extends BulkReviewRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + [
            /**
             * One reason for the whole batch, 10 to 500 characters. Each reviewer sees it.
             *
             * @example احذف رقم الهاتف من التعليق
             */
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }
}
