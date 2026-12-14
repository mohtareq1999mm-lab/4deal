<?php

namespace Modules\Ads\Repositories;

use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdMoveBatch;

class EloquentAdMoveRepository implements AdMoveRepository
{
    public function createBatch(array $attributes): AdMoveBatch
    {
        return AdMoveBatch::query()->create($attributes);
    }

    public function findBatch(int $batchId): ?AdMoveBatch
    {
        return AdMoveBatch::query()->with('targetCategory')->find($batchId);
    }

    public function claimQueued(int $batchId): ?AdMoveBatch
    {
        $claimed = AdMoveBatch::query()->whereKey($batchId)->where('status', 'queued')->update(['status' => 'running', 'started_at' => now()]);

        return $claimed === 1 ? AdMoveBatch::query()->find($batchId) : null;
    }

    public function updateBatch(AdMoveBatch $batch, array $attributes): AdMoveBatch
    {
        $batch->update($attributes);

        return $batch;
    }

    public function adIdsInCategory(int $categoryId): array
    {
        return Ad::query()->where('category_id', $categoryId)->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function admin(int $adminId): Admin
    {
        return Admin::query()->findOrFail($adminId);
    }
}
