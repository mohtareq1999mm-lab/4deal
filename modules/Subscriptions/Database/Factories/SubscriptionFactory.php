<?php

namespace Modules\Subscriptions\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Identity\Models\User;
use Modules\Subscriptions\Enums\SubscriptionSource;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Models\Subscription;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    /**
     * An approved purchase with the values of a fresh package.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $package = Package::factory()->create();

        return [
            'user_id' => User::factory(),
            'package_id' => $package->id,
            'source' => SubscriptionSource::Purchase,
            'status' => SubscriptionStatus::Approved,
            'name' => $package->getTranslations('name'),
            'price' => $package->price,
            'ads_count' => $package->ads_count,
            'period_days' => $package->period_days,
            'home_page_slots' => $package->home_page_slots,
            'top_of_category' => $package->top_of_category,
            'related_ads' => $package->related_ads,
            'unlocked_category_ids' => $package->unlocked_category_ids,
        ];
    }

    public function active(): static
    {
        return $this->state(['status' => SubscriptionStatus::Active, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29)]);
    }
}
