<?php

namespace Modules\Settings\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Modules\Settings\Models\HomeSection;

interface HomeSectionRepository
{
    /**
     * Every section in page order.
     *
     * @return Collection<int, HomeSection>
     */
    public function all(): Collection;

    /**
     * The sections that are not hidden and whose period holds `$at` (start inclusive, end exclusive), in page order.
     *
     * @return Collection<int, HomeSection>
     */
    public function visibleAt(CarbonInterface $at): Collection;

    public function find(int $id): ?HomeSection;

    /**
     * Reads the row with a lock; call it inside a transaction.
     */
    public function findForUpdate(int $id): ?HomeSection;

    /**
     * Position for a new last section.
     */
    public function nextPosition(): int;

    public function typeExists(string $type): bool;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): HomeSection;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(HomeSection $section, array $attributes): HomeSection;

    public function delete(HomeSection $section): void;

    /**
     * Sets the page order: the first id gets position 1.
     *
     * @param  list<int>  $ids
     */
    public function setOrder(array $ids): void;
}
