<?php

namespace Modules\Ads\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Ads\Database\Factories\AdRevisionFactory;

/**
 * A change to a published ad waiting for review (D17). `type`: edit, replace or correction. `status`: open, approved,
 * rejected, cancelled or superseded.
 *
 * @property int $id
 * @property int $ad_id
 * @property string $type
 * @property string $status
 * @property array<string, mixed> $payload
 * @property int $category_id
 * @property string|null $reason
 * @property Carbon|null $submitted_at
 * @property Carbon|null $decided_at
 * @property int|null $decided_by_admin_id
 */
#[UseFactory(AdRevisionFactory::class)]
class AdRevision extends Model
{
    /** @use HasFactory<AdRevisionFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Ad, $this>
     */
    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }
}
