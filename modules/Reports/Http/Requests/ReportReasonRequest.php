<?php

namespace Modules\Reports\Http\Requests;

use App\Support\Validation\ArabicRequired;
use Illuminate\Foundation\Http\FormRequest;

class ReportReasonRequest extends FormRequest
{
    /**
     * A report reason (Epic 9 D16): both names and the order; `is_active` left out keeps its value (new reasons start active).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** Names by language. */
            'name' => ['required', 'array'],
            /**
             * Arabic name (required, must contain Arabic letters, up to 100 characters).
             *
             * @example احتيال
             */
            'name.ar' => [new ArabicRequired, 'max:100'],
            /**
             * English name (required, up to 100 characters).
             *
             * @example Fraud
             */
            'name.en' => ['required', 'string', 'max:100'],
            /**
             * Sort order, lowest first.
             *
             * @example 1
             */
            'position' => ['required', 'integer', 'min:0', 'max:65535'],
            /**
             * Whether users may pick the reason. `false` deactivates it.
             *
             * @example true
             */
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
