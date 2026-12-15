<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MoveToSubscriptionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * One of your own subscriptions, started and not ended.
             *
             * @example 7
             */
            'subscription_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
