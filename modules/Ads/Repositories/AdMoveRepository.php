<?php

namespace Modules\Ads\Repositories;

use Modules\Admin\Models\Admin;
use Modules\Ads\Models\AdMoveBatch;

interface AdMoveRepository
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createBatch(array $attributes): AdMoveBatch;

    /**
     * The batch with its target category loaded; null when there is no such batch.
     */
    public function findBatch(int $batchId): ?AdMoveBatch;

    /**
     * Moves a `queued` batch to `running` in one statement and returns it; null when it was not queued, so a
     * repeated job does nothing.
     */
    public function claimQueued(int $batchId): ?AdMoveBatch;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateBatch(AdMoveBatch $batch, array $attributes): AdMoveBatch;

    /**
     * Ids of every ad in the category that is not soft-deleted (D30).
     *
     * @return list<int>
     */
    public function adIdsInCategory(int $categoryId): array;

    public function admin(int $adminId): Admin;
}
