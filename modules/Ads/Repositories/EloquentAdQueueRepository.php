<?php

namespace Modules\Ads\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Ads\Models\Ad;

class EloquentAdQueueRepository implements AdQueueRepository
{
    private const COLUMNS = ['queue_category_id', 'queue_position', 'queue_pin_position', 'queue_first_entered_at'];

    public function refreshQueueColumns(Ad $ad): void
    {
        $fresh = Ad::query()->withTrashed()->whereKey($ad->id)->first(self::COLUMNS);

        if ($fresh !== null) {
            $ad->forceFill($fresh->only(self::COLUMNS))->syncOriginalAttributes(self::COLUMNS);
        }
    }

    public function lockTurn(int $categoryId): array
    {
        DB::table('category_queues')->insertOrIgnore(['category_id' => $categoryId]);
        $row = DB::table('category_queues')->where('category_id', $categoryId)->lockForUpdate()->first();

        return [
            'first_ad_id' => $row->first_ad_id === null ? null : (int) $row->first_ad_id,
            'turn_started_at' => $row->turn_started_at === null ? null : Carbon::parse($row->turn_started_at),
            'turn_ends_at' => $row->turn_ends_at === null ? null : Carbon::parse($row->turn_ends_at),
        ];
    }

    public function setTurn(int $categoryId, ?int $firstAdId, ?CarbonInterface $startedAt, ?CarbonInterface $endsAt): void
    {
        DB::table('category_queues')->where('category_id', $categoryId)->update(['first_ad_id' => $firstAdId, 'turn_started_at' => $startedAt, 'turn_ends_at' => $endsAt]);
    }

    public function firstAdId(int $categoryId): ?int
    {
        $id = Ad::query()->where('queue_category_id', $categoryId)->whereNull('queue_pin_position')->orderBy('queue_position')->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    public function minPosition(int $categoryId): ?int
    {
        $position = Ad::query()->where('queue_category_id', $categoryId)->min('queue_position');

        return $position === null ? null : (int) $position;
    }

    public function maxPosition(int $categoryId): ?int
    {
        $position = Ad::query()->where('queue_category_id', $categoryId)->max('queue_position');

        return $position === null ? null : (int) $position;
    }

    public function adIds(int $categoryId): array
    {
        return Ad::query()->where('queue_category_id', $categoryId)->orderBy('queue_position')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function queueAds(int $categoryId): Collection
    {
        return Ad::query()->where('queue_category_id', $categoryId)->orderBy('queue_position')->orderBy('id')->get();
    }

    public function pinnedAdIds(int $categoryId): array
    {
        return Ad::query()->where('queue_category_id', $categoryId)->whereNotNull('queue_pin_position')->orderBy('queue_pin_position')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function rotatingAdIds(int $categoryId): array
    {
        return Ad::query()->where('queue_category_id', $categoryId)->whereNull('queue_pin_position')->orderBy('queue_position')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function setPinPosition(int $adId, ?int $position): void
    {
        Ad::query()->whereKey($adId)->update(['queue_pin_position' => $position]);
    }

    public function reorderRotating(array $adIds): void
    {
        $places = Ad::query()->whereKey($adIds)->orderBy('queue_position')->orderBy('id')->pluck('queue_position')->all();

        foreach ($adIds as $index => $adId) {
            Ad::query()->whereKey($adId)->update(['queue_position' => $places[$index]]);
        }
    }

    public function enter(Ad $ad, int $position): void
    {
        $enteredAt = $ad->queue_first_entered_at ?? now();
        Ad::query()->whereKey($ad->id)->update(['queue_category_id' => $ad->category_id, 'queue_position' => $position, 'queue_first_entered_at' => $enteredAt]);
        $ad->forceFill(['queue_category_id' => $ad->category_id, 'queue_position' => $position, 'queue_first_entered_at' => $enteredAt])->syncOriginalAttributes(self::COLUMNS);
    }

    public function moveToPosition(int $adId, int $position): void
    {
        Ad::query()->whereKey($adId)->update(['queue_position' => $position]);
    }

    public function leave(Ad $ad): void
    {
        Ad::query()->withTrashed()->whereKey($ad->id)->update(['queue_category_id' => null, 'queue_position' => null, 'queue_pin_position' => null]);
        $ad->forceFill(['queue_category_id' => null, 'queue_position' => null, 'queue_pin_position' => null])->syncOriginalAttributes(self::COLUMNS);
    }

    public function categoryIdsDue(CarbonInterface $now): array
    {
        return DB::table('category_queues')->where('turn_ends_at', '<=', $now)->pluck('category_id')->map(fn ($id): int => (int) $id)->all();
    }

    public function find(int $adId): ?Ad
    {
        return Ad::query()->withTrashed()->find($adId);
    }

    public function adIdsInSubscription(int $subscriptionId): array
    {
        return Ad::query()->where('subscription_id', $subscriptionId)->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function endedAdIds(): array
    {
        return Ad::query()->whereNotNull('queue_category_id')->whereDoesntHave('subscription', fn ($query) => $query->running())->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }
}
