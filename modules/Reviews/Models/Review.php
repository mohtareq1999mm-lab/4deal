<?php

namespace Modules\Reviews\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Ads\Models\Ad;
use Modules\Identity\Models\User;
use Modules\Reviews\Database\Factories\ReviewFactory;
use Modules\Reviews\Enums\ReviewStatus;

/**
 * A user's review of an ad and its advertiser (Epic 9 D2 to D6). `ad_id`, `ad_stars` and `comment` are null after the ad is purged (D11).
 *
 * @property int $id
 * @property int|null $ad_id
 * @property int $user_id
 * @property int $advertiser_id
 * @property int|null $ad_stars
 * @property int|null $advertiser_stars
 * @property string|null $comment
 * @property ReviewStatus $status
 * @property string|null $rejection_reason
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Ad|null $ad
 * @property-read User $user
 */
#[UseFactory(ReviewFactory::class)]
class Review extends Model
{
    /** @use HasFactory<ReviewFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'ad_stars' => 'integer',
            'advertiser_stars' => 'integer',
            'status' => ReviewStatus::class,
        ];
    }

    /**
     * Read only: the Reviews module never writes the ad (D9 goes through the Ads module). Deleted ads included (D15).
     *
     * @return BelongsTo<Ad, $this>
     */
    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class)->withTrashed();
    }

    /**
     * The reviewer.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
