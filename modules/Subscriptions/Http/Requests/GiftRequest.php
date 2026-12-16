<?php

namespace Modules\Subscriptions\Http\Requests;

use App\Support\Time\BusinessTime;
use Illuminate\Foundation\Http\FormRequest;

class GiftRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * The package to give. Any package, on sale or stopped.
             *
             * @example 4
             */
            'package_id' => ['required', 'integer', 'exists:packages,id'],
            /**
             * First day of the gift (Cairo date), today or later.
             *
             * @example 2026-12-20
             */
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.app(BusinessTime::class)->now()->toDateString()],
            /**
             * Last day of the gift (Cairo date), on or after the start. The gift ends at the end of that day.
             *
             * @example 2027-01-18
             */
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];
    }
}
