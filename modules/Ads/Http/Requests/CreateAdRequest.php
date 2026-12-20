<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Ads\Services\AdInput;

class CreateAdRequest extends FormRequest
{
    /**
     * Arabic-Indic and Eastern Arabic digits in the price are read as 0 to 9 (Epic 7 D20).
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['price' => AdInput::normalizePrice($this->input('price'))]);
    }

    /**
     * Shape only. The category's fields, the gallery limits, the area and the contact rule are checked by `AdInput`.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * A visible leaf subcategory (`GET /categories/{id}/form` lists its fields).
             *
             * @example 12
             */
            'category_id' => ['required', 'integer', 'min:1'],
            /**
             * @example شقة للإيجار في مدينة نصر
             */
            'title' => AdInput::commonRules()['title'],
            /**
             * @example شقة واسعة بالقرب من المواصلات.
             */
            'description' => AdInput::commonRules()['description'],
            /**
             * Whole Egyptian pounds, at least 1, or null for no price.
             *
             * @example 9000
             */
            'price' => AdInput::commonRules()['price'],
            /**
             * A visible area (not a governorate).
             *
             * @example 30
             */
            'area_id' => AdInput::commonRules()['area_id'],
            /**
             * Egyptian mobile number (10, 11, 12 or 15 prefix), checked by the ad rules after it is normalised; `01001234567` is stored as `+201001234567`.
             *
             * @example 01001234567
             */
            'phone' => ['nullable', 'string', 'max:30'],
            /**
             * @example null
             */
            'whatsapp' => ['nullable', 'string', 'max:30'],
            /**
             * Show the phone number to signed-in visitors. At least one number must be present and shown.
             *
             * @example true
             */
            'show_phone' => AdInput::commonRules()['show_phone'],
            /**
             * @example false
             */
            'show_whatsapp' => AdInput::commonRules()['show_whatsapp'],
            /**
             * Field values by category field id: text, number, true or false, `Y-m-d`, an option id, or a list of option ids.
             *
             * @example {"41": 3, "42": [7, 9]}
             */
            'values' => AdInput::commonRules()['values'],
            /**
             * Files of images and video fields by field id: a list of `upload_id`s (and YouTube links where the field allows them).
             *
             * @example {"45": [101, "https://youtu.be/dQw4w9WgXcQ"]}
             */
            'media' => AdInput::commonRules()['media'],
            /**
             * One of your own subscriptions to post a paid ad in it, taking its lowest free place. Leave it out to post a free ad on the free allowance.
             *
             * @example 7
             */
            'subscription_id' => ['nullable', 'integer', 'min:1'],
            /**
             * `upload_id`s for the ad gallery, in display order.
             *
             * @example [101, 102]
             */
            'gallery' => ['nullable', 'array'],
        ];
    }
}
