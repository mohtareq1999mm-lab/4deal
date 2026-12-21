<?php

namespace Modules\Reports\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Reports\Enums\ReportStatus;

class ReportQueueRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Only reports in this status.
             *
             * @example open
             */
            'status' => ['nullable', Rule::enum(ReportStatus::class)],
            /**
             * Only reports with this reason.
             *
             * @example 3
             */
            'reason_id' => ['nullable', 'integer', 'min:1'],
            /**
             * Only reports of this ad.
             *
             * @example 42
             */
            'ad_id' => ['nullable', 'integer', 'min:1'],
            /**
             * Page size, 1 to 100.
             *
             * @example 15
             */
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            /**
             * @example 1
             */
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
