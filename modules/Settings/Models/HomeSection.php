<?php

namespace Modules\Settings\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Ads\Models\MediaUpload;
use Modules\Settings\Enums\HomeSectionType;
use Spatie\Translatable\HasTranslations;

/**
 * One section of the home page (Epic 8 D10). Types: `banner`, `categories`, `ads_slider`, `text`.
 *
 * @property int $id
 * @property HomeSectionType $type
 * @property string|null $single_type
 * @property int $position
 * @property bool $is_hidden
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property string|null $link
 * @property int|null $media_upload_id
 * @property list<int>|null $category_ids
 * @property MediaUpload|null $mediaUpload
 */
class HomeSection extends Model
{
    use HasTranslations;

    /** @var list<string> */
    public array $translatable = ['content'];

    protected $fillable = ['type', 'single_type', 'position', 'is_hidden', 'starts_at', 'ends_at', 'content', 'link', 'media_upload_id', 'category_ids'];

    protected function casts(): array
    {
        return ['type' => HomeSectionType::class, 'is_hidden' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'category_ids' => 'array'];
    }

    /**
     * @return BelongsTo<MediaUpload, $this>
     */
    public function mediaUpload(): BelongsTo
    {
        return $this->belongsTo(MediaUpload::class);
    }
}
