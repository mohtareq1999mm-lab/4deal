<?php

namespace Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Identity\Http\Requests\Concerns\CleansMobile;
use Modules\Identity\Support\MobileNumber;

class ChangeMobileRequest extends FormRequest
{
    use CleansMobile;

    protected function prepareForValidation(): void
    {
        $this->cleanMobile();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mobile' => ['required', 'string', 'regex:'.MobileNumber::PATTERN],
        ];
    }
}
