<?php

namespace Modules\Payments\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Files\PrivateFileStore;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Admin\Repositories\AdminRepository;
use Modules\Audit\Actions\AuditLogger;
use Modules\Coupons\Services\CouponService;
use Modules\Identity\Models\User;
use Modules\Identity\Repositories\UserRepository;
use Modules\Payments\Enums\PaymentRequestStatus;
use Modules\Payments\Enums\Permission;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Notifications\PaymentRequestSubmittedNotification;
use Modules\Payments\Repositories\PaymentRequestRepository;
use Modules\Payments\Support\PaymentMethod;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Repositories\PackageRepository;
use Modules\Subscriptions\Repositories\SubscriptionRepository;
use Symfony\Component\HttpFoundation\Response;

/**
 * The user side of a payment request: submit with one proof file and an optional coupon (and tell the reviewing Admins, D19), read, and cancel while pending (D4 to D8, D13, D16).
 * The request freezes the package terms and a copy of the method, so the user gets what they saw and paid for.
 */
class PaymentRequestService
{
    public const PROOF_MAX_KB = 5120;

    /** @var array<string, string> mime type => extension */
    public const PROOF_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

    public function __construct(
        private PaymentRequestRepository $requests,
        private PackageRepository $packages,
        private SubscriptionRepository $subscriptions,
        private UserRepository $users,
        private PaymentMethodService $methods,
        private PrivateFileStore $files,
        private AuditLogger $audit,
        private AdminRepository $admins,
        private CouponService $coupons,
    ) {}

    /**
     * Locks the user row, then the package row; one pending request per user and package (D8).
     *
     * @throws ValidationException 422 for an unknown or disabled method, an unknown package, or a bad proof file
     * @throws ApiException 409 `packages.not_on_sale`, `payments.request_pending`, 422 `coupons.*`, 429 `auth.too_many_attempts`
     */
    public function submit(User $user, int $packageId, ?string $methodId, ?UploadedFile $proof, ?string $couponCode = null): PaymentRequest
    {
        $method = $methodId === null ? null : ($this->methods->findEnabled($methodId)
            ?? throw ValidationException::withMessages(['method_id' => [__('validation.in', ['attribute' => 'method_id'])]]));
        $extension = $proof === null ? null : ($this->files->extensionOf($proof, self::PROOF_TYPES, self::PROOF_MAX_KB)
            ?? throw ValidationException::withMessages(['proof' => [__('validation.mimetypes', ['attribute' => 'proof', 'values' => implode(', ', self::PROOF_TYPES)])]]));

        return DB::transaction(function () use ($user, $packageId, $method, $proof, $extension, $couponCode): PaymentRequest {
            $this->users->findForUpdate($user->id);
            $package = $this->packages->findForUpdate($packageId)
                ?? throw ValidationException::withMessages(['package_id' => [__('validation.exists', ['attribute' => 'package_id'])]]);

            if (! $package->is_on_sale) {
                throw new ApiException(ErrorCode::PackagesNotOnSale);
            }

            if ($this->requests->hasPending($user->id, $package->id)) {
                throw new ApiException(ErrorCode::PaymentsRequestPending);
            }

            $quote = $couponCode === null ? null : $this->coupons->check($user->id, $package->id, $package->price, $couponCode, lock: true);

            $this->assertPaymentDetailsMatchTotal($quote->total ?? $package->price, $method, $proof);

            $request = $this->requests->create([
                'user_id' => $user->id,
                'package_id' => $package->id,
                'status' => PaymentRequestStatus::Pending,
                'package_snapshot' => $this->snapshotOf($package),
                'method_id' => $method?->id,
                'method' => $method?->toArray(),
                'price' => $package->price,
                'discount' => $quote->discount ?? 0,
                'total' => $quote->total ?? $package->price,
                'coupon_id' => $quote?->couponId,
                'coupon_code' => $quote?->code,
                'coupon_discount_type' => $quote?->discountType,
                'coupon_discount_value' => $quote?->discountValue,
                'proof_path' => $proof === null ? null : $this->files->put($proof, 'payment-proofs', $extension),
            ]);

            if ($quote !== null) {
                $this->coupons->reserve($quote, $user->id, $request->id);
            }

            Notification::send(
                $this->admins->activeWithPermission(Permission::ViewPayments->value),
                new PaymentRequestSubmittedNotification($request->package_snapshot['name'], $request->total, $user->name),
            );

            return $request;
        });
    }

    /**
     * A total above 0 needs a method and a proof; a total of 0 takes neither (D13). Known only after the coupon check.
     *
     * @throws ValidationException 422
     */
    private function assertPaymentDetailsMatchTotal(int $total, ?PaymentMethod $method, ?UploadedFile $proof): void
    {
        $errors = [];

        foreach (['method_id' => $method, 'proof' => $proof] as $field => $sent) {
            if (($total > 0) === ($sent === null)) {
                $errors[$field] = [__($total > 0 ? 'validation.required' : 'validation.prohibited', ['attribute' => $field])];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The frozen package terms (D7): the name and every field a subscription copies.
     *
     * @return array<string, mixed>
     */
    public function snapshotOf(Package $package): array
    {
        return $this->subscriptions->copiedTerms($package);
    }

    /**
     * @return LengthAwarePaginator<int, PaymentRequest>
     */
    public function paginateMine(User $user, int $perPage): LengthAwarePaginator
    {
        return $this->requests->paginateForUser($user->id, $perPage);
    }

    /**
     * @throws ApiException 404 an unknown request or another user's
     */
    public function findMine(User $user, int $id): PaymentRequest
    {
        return $this->requests->findOwned($user->id, $id) ?? throw new ApiException(ErrorCode::NotFound);
    }

    /**
     * Streams the owner's proof file (D13).
     *
     * @throws ApiException 404
     */
    public function proofOf(User $user, int $id): Response
    {
        return $this->files->stream($this->findMine($user, $id)->proof_path ?? throw new ApiException(ErrorCode::NotFound));
    }

    /**
     * The owner cancels a pending request (D5). The request row is locked, so a cancel and an Admin action never both win.
     *
     * @throws ApiException 404, 409 `payments.request_not_pending`
     */
    public function cancel(User $user, int $id): PaymentRequest
    {
        return DB::transaction(function () use ($user, $id): PaymentRequest {
            $request = $this->requests->findOwnedForUpdate($user->id, $id) ?? throw new ApiException(ErrorCode::NotFound);

            if (! $request->isPending()) {
                throw new ApiException(ErrorCode::PaymentsRequestNotPending);
            }

            $this->requests->update($request, ['status' => PaymentRequestStatus::Cancelled]);
            $this->coupons->release($request->id);
            $this->audit->log('payment.cancelled', $request, ['status' => PaymentRequestStatus::Pending->value], ['status' => PaymentRequestStatus::Cancelled->value], actor: $user);

            return $request;
        });
    }
}
