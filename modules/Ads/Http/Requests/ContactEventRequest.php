<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Ads\Enums\ContactEventType;

class ContactEventRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // A reveal has its own endpoint, `POST /ads/{ad}/contact`.
        return ['type' => ['required', 'string', Rule::enum(ContactEventType::class)->except(ContactEventType::Reveal)]];
    }
}
