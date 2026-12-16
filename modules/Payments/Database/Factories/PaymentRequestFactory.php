<?php

namespace Modules\Payments\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Identity\Models\User;
use Modules\Payments\Enums\PaymentRequestStatus;
use Modules\Payments\Models\PaymentRequest;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Repositories\SubscriptionRepository;

/**
 * @extends Factory<PaymentRequest>
 */
class PaymentRequestFactory extends Factory
{
    protected $model = PaymentRequest::class;

    /**
     * A pending request for a fresh package and a Vodafone Cash method; the proof path is only a name (no file).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $package = Package::factory()->create();
        $methodId = (string) Str::uuid();

        return [
            'user_id' => User::factory(),
            'package_id' => $package->id,
            'status' => PaymentRequestStatus::Pending,
            'package_snapshot' => app(SubscriptionRepository::class)->copiedTerms($package->refresh()),
            'method_id' => $methodId,
            'method' => [
                'id' => $methodId,
                'type' => 'manual',
                'name' => ['ar' => 'فودافون كاش', 'en' => 'Vodafone Cash'],
                'instructions' => ['ar' => 'حوّل المبلغ', 'en' => 'Transfer the amount'],
                'account_number' => '01000000000',
                'enabled' => true,
            ],
            'price' => $package->price,
            'discount' => 0,
            'total' => $package->price,
            'proof_path' => 'payment-proofs/'.Str::uuid().'.png',
        ];
    }
}
