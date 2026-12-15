<?php

namespace Modules\Ads\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Catalog\Models\Category;

/**
 * A batch move of ads to another category (D29).
 *
 * @property int $id
 * @property int $admin_id
 * @property int $target_category_id
 * @property int|null $source_category_id
 * @property list<int>|null $ad_ids
 * @property string $status
 * @property int $total
 * @property int $moved
 * @property list<array{ad_id: int, code: string}>|null $failures
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 */
class AdMoveBatch extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['ad_ids' => 'array', 'failures' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function targetCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'target_category_id');
    }
}
