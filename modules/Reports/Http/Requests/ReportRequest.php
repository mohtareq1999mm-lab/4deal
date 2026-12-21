<?php

namespace Modules\Reports\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportRequest extends FormRequest
{
    /**
     * A report of an ad (Epic 9 D17): an active reason and an optional note.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * An active reason id from `GET /report-reasons`.
             *
             * @example 1
             */
            'reason_id' => ['required', 'integer', Rule::exists('report_reasons', 'id')->where('is_active', true)],
            /**
             * Plain text note (optional, up to 1000 characters).
             *
             * @example السعر المكتوب غير حقيقي.
             */
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
