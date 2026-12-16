<?php

namespace Modules\Payments\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Payments\Services\PaymentMethodService;

class PaymentMethodController extends Controller
{
    public function __construct(private PaymentMethodService $methods) {}

    /**
     * List payment methods
     *
     * The enabled payment methods with name and instructions in the reader's language (`Accept-Language`, Arabic by default) and the account number to pay to. A change by the Admin shows at once. Signed-in users only.
     *
     * @errors auth.unauthenticated
     */
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success($this->methods->enabledFor(app()->getLocale()));
    }
}
