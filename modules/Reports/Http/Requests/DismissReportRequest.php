<?php

namespace Modules\Reports\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DismissReportRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Optional Admin note, kept on the report and in the audit log. The reporter does not see it.
             *
             * @example لا مخالفة في الإعلان
             */
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
