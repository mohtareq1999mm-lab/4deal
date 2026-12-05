<?php

namespace Modules\Identity\Http\Requests\Concerns;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Modules\Identity\Support\MobileNumber;

/**
 * Refuses Arabic digits and turns a typed mobile number into +20XXXXXXXXXX when it can.
 */
trait CleansMobile
{
    protected function cleanMobile(): void
    {
        $mobile = $this->input('mobile');

        if (is_string($mobile) && MobileNumber::hasArabicDigits($mobile)) {
            throw new ApiException(ErrorCode::ArabicDigitsNotAllowed, ['mobile' => [ErrorCode::ArabicDigitsNotAllowed->message()]]);
        }

        $this->merge(['mobile' => is_string($mobile) ? (MobileNumber::normalize($mobile) ?? $mobile) : $mobile]);
    }
}
