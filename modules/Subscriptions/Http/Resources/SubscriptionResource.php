<?php

namespace Modules\Subscriptions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Subscriptions\Enums\SubscriptionSource;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Subscription;

/**
 * One subscription card: state, dates, ads and home page places used and left, in the request language (D23).
 *
 * @property Subscription $resource
 */
class SubscriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $subscription = $this->resource;
        $locale = app()->getLocale();
        $name = $subscription->nameIn($locale);
        $adsUsed = $subscription->ads_used ?? $subscription->ads()->whereNotNull('subscription_position')->count();
        $placesUsed = $subscription->home_page_used ?? $subscription->ads()->where('show_on_home_page', true)->count();
        $isGiftNotStarted = $subscription->source === SubscriptionSource::AdminGift && $subscription->status === SubscriptionStatus::Approved;

        return [
            'id' => $subscription->id,
            'source' => $subscription->source->value,
            'state' => $subscription->status->value,
            'package_id' => $subscription->package_id,
            'package_name' => $name,
            'starts_at' => $subscription->starts_at?->toIso8601String(),
            'ends_at' => $subscription->ends_at?->toIso8601String(),
            'ads_count' => $subscription->ads_count,
            'ads_used' => $adsUsed,
            'ads_left' => max(0, $subscription->ads_count - $adsUsed),
            'home_page_slots' => $subscription->home_page_slots,
            'home_page_used' => $placesUsed,
            'home_page_left' => max(0, $subscription->home_page_slots - $placesUsed),
            'choice_ends_at' => $subscription->choice_ends_at?->toIso8601String(),
            'card_text' => $isGiftNotStarted ? __('subscriptions.gift_card', ['package' => $name, 'starts' => $subscription->startsOn(), 'ends' => $subscription->endsOn()]) : null,
        ];
    }
}
