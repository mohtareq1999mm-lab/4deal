<?php

namespace Modules\Identity\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Identity\Http\Requests\ChangeAreaRequest;
use Modules\Identity\Http\Requests\ChangeLanguageRequest;
use Modules\Identity\Http\Requests\ChangeMobileRequest;
use Modules\Identity\Http\Requests\ChangePasswordRequest;
use Modules\Identity\Http\Requests\ConfirmEmailChangeRequest;
use Modules\Identity\Http\Requests\RequestEmailChangeRequest;
use Modules\Identity\Http\Resources\AccountResource;
use Modules\Identity\Models\User;
use Modules\Identity\Services\AccountService;

class AccountController extends Controller
{
    public function __construct(private AccountService $account) {}

    /**
     * Change password
     *
     * Needs the current password. Signs out every other session (this one stays), and emails a notice.
     * A Google-only account has no password and must use Forgot password first. Wrong current password: `auth.current_password_wrong`.
     */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $token = $request->cookie(config('identity.sessions.api.cookie'));

        $this->account->changePassword($this->user($request), $request->validated('current_password'), $request->validated('password'), is_string($token) ? $token : null);

        return ApiResponse::message('password_changed');
    }

    /**
     * Request an email change
     *
     * Sends a 6-digit code to the new email (same code rules as registration). The email does not change yet.
     * A taken email is refused with `identity.email_taken`.
     */
    public function requestEmailChange(RequestEmailChangeRequest $request): JsonResponse
    {
        $this->account->requestEmailChange($this->user($request), $request->validated('email'));

        return ApiResponse::message('email_change_requested');
    }

    /**
     * Confirm an email change
     *
     * Applies the new email when the code is right, and emails a notice to the old address.
     * Errors: `auth.code_invalid`, `auth.code_expired`, `auth.code_burned`, `identity.email_taken`.
     */
    public function confirmEmailChange(ConfirmEmailChangeRequest $request): JsonResponse
    {
        return ApiResponse::success(new AccountResource($this->account->confirmEmailChange($this->user($request), $request->validated('code'))));
    }

    /**
     * Change mobile number
     *
     * Accepts the number with or without a leading 0, +20 or 0020, and stores +20XXXXXXXXXX. English digits only.
     * The number is not verified. Adding a number ends the "number missing" state after an Admin released it.
     * Errors: `identity.mobile_taken`, `identity.arabic_digits_not_allowed`.
     */
    public function changeMobile(ChangeMobileRequest $request): JsonResponse
    {
        return ApiResponse::success(new AccountResource($this->account->changeMobile($this->user($request), $request->validated('mobile'))));
    }

    /**
     * Change language preference
     *
     * Saves the language (`ar` or `en`) used for the user's emails and notices.
     */
    public function changeLanguage(ChangeLanguageRequest $request): JsonResponse
    {
        return ApiResponse::success(new AccountResource($this->account->changeLanguage($this->user($request), $request->validated('locale'))));
    }

    /**
     * Set or clear my area
     *
     * Send `area_id` (a visible area, not a governorate) or `null` to clear it. The field must be present.
     * An area the Admin hid later stays on the account, and sending it again is accepted; a hidden area cannot be newly chosen.
     * The response shows `area` with its governorate in the request language, or `null`.
     * Errors: `locations.must_be_area`.
     */
    public function changeArea(ChangeAreaRequest $request): JsonResponse
    {
        return ApiResponse::success(new AccountResource($this->account->changeArea($this->user($request), $request->validated('area_id'))));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user('api');
    }
}
