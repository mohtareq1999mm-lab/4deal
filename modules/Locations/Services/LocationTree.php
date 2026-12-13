<?php

namespace Modules\Locations\Services;

use Illuminate\Support\Facades\Cache;
use Modules\Locations\Models\Location;
use Modules\Locations\Repositories\LocationRepository;
use Throwable;

/**
 * The whole location tree, hidden locations included, cached in the failover store under one key.
 * Every write clears it after commit. The public tree is cut from the same cached copy.
 */
class LocationTree
{
    public const CACHE_KEY = 'locations.tree';

    private const CACHE_SECONDS = 600;

    public function __construct(private LocationRepository $locations) {}

    /**
     * @return list<array{id: int, name: array{ar: string|null, en: string|null}, position: int, is_hidden: bool, areas: list<array{id: int, name: array{ar: string|null, en: string|null}, position: int, is_hidden: bool}>}>
     */
    public function all(): array
    {
        return Cache::store('failover')->remember(self::CACHE_KEY, self::CACHE_SECONDS, fn () => $this->build());
    }

    /**
     * Visible locations only (a hidden governorate hides its areas). Names are plain text in the language, Arabic when missing.
     *
     * @return list<array{id: int, name: string, areas: list<array{id: int, name: string}>}>
     */
    public function visible(string $language): array
    {
        $governorates = [];

        foreach ($this->all() as $governorate) {
            if ($governorate['is_hidden']) {
                continue;
            }

            $areas = [];

            foreach ($governorate['areas'] as $area) {
                if (! $area['is_hidden']) {
                    $areas[] = ['id' => $area['id'], 'name' => $this->nameIn($area['name'], $language)];
                }
            }

            $governorates[] = ['id' => $governorate['id'], 'name' => $this->nameIn($governorate['name'], $language), 'areas' => $areas];
        }

        return $governorates;
    }

    /**
     * Clears every store behind the failover store, so a copy left in a store that was down cannot come back.
     */
    public function forget(): void
    {
        foreach (config('cache.stores.failover.stores') as $store) {
            try {
                Cache::store($store)->forget(self::CACHE_KEY);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * @param  array{ar: string|null, en: string|null}  $name
     */
    private function nameIn(array $name, string $language): string
    {
        return (string) (($name[$language] ?? null) ?: $name['ar']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function build(): array
    {
        $byParent = $this->locations->all()->groupBy(fn (Location $location) => $location->parent_id ?? 0);

        $node = fn (Location $location): array => [
            'id' => $location->id,
            'name' => ['ar' => $location->getTranslation('name', 'ar', false) ?: null, 'en' => $location->getTranslation('name', 'en', false) ?: null],
            'position' => $location->position,
            'is_hidden' => $location->hidden_at !== null,
        ];

        return $byParent->get(0, collect())
            ->map(fn (Location $governorate) => $node($governorate) + ['areas' => $byParent->get($governorate->id, collect())->map($node)->values()->all()])
            ->values()
            ->all();
    }
}
