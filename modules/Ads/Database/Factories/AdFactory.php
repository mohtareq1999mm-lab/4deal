<?php

namespace Modules\Ads\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Catalog\Models\Category;
use Modules\Identity\Models\User;
use Modules\Locations\Models\Location;
use Modules\Subscriptions\Models\Subscription;

/**
 * One state per status. The default is a new ad waiting for review.
 *
 * @extends Factory<Ad>
 */
class AdFactory extends Factory
{
    protected $model = Ad::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'category_id' => Category::factory(),
            'area_id' => fn (): int => Location::factory()->areaOf(Location::factory()->create())->create()->id,
            'status' => AdStatus::Pending,
            'source' => 'free',
            'title' => 'إعلان '.fake()->unique()->numerify('#####'),
            'description' => fake()->sentence(12),
            'price' => fake()->numberBetween(100, 100000),
            'phone' => '+2010'.fake()->numerify('########'),
            'show_phone' => true,
            'show_whatsapp' => false,
            'submitted_at' => now(),
        ];
    }

    /**
     * A paid ad holding a place in the subscription.
     */
    public function inSubscription(Subscription $subscription, int $position): static
    {
        return $this->state(['user_id' => $subscription->user_id, 'source' => 'subscription', 'subscription_id' => $subscription->id, 'subscription_position' => $position]);
    }

    public function pending(): static
    {
        return $this->state(['status' => AdStatus::Pending]);
    }

    public function live(): static
    {
        return $this->state([
            'status' => AdStatus::Live,
            'published_at' => now()->subDay(),
            'expires_at' => now()->addDays(9),
        ]);
    }

    public function paused(): static
    {
        return $this->live()->state(['status' => AdStatus::Paused]);
    }

    public function rejected(): static
    {
        return $this->state(['status' => AdStatus::Rejected, 'rejection_reason' => 'الصور غير واضحة']);
    }

    public function expired(): static
    {
        return $this->state([
            'status' => AdStatus::Expired,
            'published_at' => now()->subDays(12),
            'expires_at' => now()->subDays(2),
        ]);
    }

    public function suspended(): static
    {
        return $this->live()->state([
            'status' => AdStatus::Suspended,
            'status_before_suspension' => AdStatus::Live,
            'suspension_mode' => 'correction',
            'suspension_reason' => 'محتوى مخالف',
        ]);
    }
}
