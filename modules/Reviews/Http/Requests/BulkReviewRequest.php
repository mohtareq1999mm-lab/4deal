<?php

namespace Modules\Reviews\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Reviews\Services\ReviewModerationService;

class BulkReviewRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Review ids, 1 to 100. Ids that are not pending are skipped.
             *
             * @example [12, 13, 14]
             */
            'ids' => ['required', 'array', 'min:1', 'max:'.ReviewModerationService::MAX_BULK],
            'ids.*' => ['integer', 'min:1'],
        ];
    }
}
