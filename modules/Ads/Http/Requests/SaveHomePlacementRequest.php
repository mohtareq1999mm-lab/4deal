<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Place an ad on the home slider (`POST`) or change a placement's hours (`PUT`).
 */
class SaveHomePlacementRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');
        $required = $creating ? 'required' : 'sometimes';

        return [
            /**
             * The ad to place, sent on create only.
             *
             * @example 42
             */
            'ad_id' => $creating ? ['required', 'integer', 'min:1'] : ['prohibited'],
            /**
             * First hour of the placement, Cairo time, `Y-m-dTH:00`.
             *
             * @example 2026-12-25T14:00
             */
            'starts_at' => [$required, 'date_format:Y-m-d\TH:00'],
            /**
             * The placement is gone from this hour, Cairo time, `Y-m-dTH:00`; it must be after the start and in the future.
             *
             * @example 2026-12-31T00:00
             */
            'ends_at' => [$required, 'date_format:Y-m-d\TH:00'],
            /**
             * Admin override: place any live visible ad, a free one included. Sent on create only. Default false.
             *
             * @example false
             */
            'is_override' => $creating ? ['sometimes', 'boolean'] : ['prohibited'],
        ];
    }
}
