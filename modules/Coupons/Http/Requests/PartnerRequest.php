<?php

namespace Modules\Coupons\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Coupons\Models\Partner;

class PartnerRequest extends FormRequest
{
    /**
     * The full partner. Editing replaces every field: an optional field left out is cleared.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Partner|null $partner */
        $partner = $this->route('partner');

        return [
            /**
             * Partner name, not translated, unique ignoring case, up to 100 characters.
             *
             * @example KFC
             */
            'name' => ['required', 'string', 'max:100', Rule::unique('partners', 'name')->ignore($partner?->id)],
            /**
             * Contact person (optional, up to 100 characters).
             *
             * @example Ahmed Ali
             */
            'contact_name' => ['nullable', 'string', 'max:100'],
            /**
             * Contact phone (optional, up to 30 characters).
             *
             * @example +201012345678
             */
            'phone' => ['nullable', 'string', 'max:30'],
            /**
             * Contact email (optional).
             *
             * @example deals@kfc.example
             */
            'email' => ['nullable', 'email', 'max:255'],
            /**
             * Free note for the Admins (optional, up to 1000 characters).
             *
             * @example Summer deal, 20% on the gold package.
             */
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
