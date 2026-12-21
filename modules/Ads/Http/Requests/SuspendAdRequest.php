<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Ads\Enums\SuspensionMode;

class SuspendAdRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Why the ad is suspended. The owner sees it.
             *
             * @example محتوى مخالف لسياسة النشر
             */
            'reason' => ['required', 'string', 'max:1000'],
            /**
             * `correction`: the owner may send up to 3 corrections for review. `final`: the owner can only see the ad and the reason.
             *
             * @example correction
             */
            'mode' => ['required', Rule::enum(SuspensionMode::class)],
        ];
    }
}
