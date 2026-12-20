<?php

namespace Modules\Ads\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Ads\Database\Factories\MediaUploadFactory;

/**
 * A file the user sent through a presigned URL (D37) and who uses it (D39).
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $admin_id
 * @property string $path
 * @property string $kind
 * @property int $declared_size
 * @property string $declared_mime
 * @property int|null $category_field_id
 * @property int|null $ad_id
 * @property int|null $ad_revision_id
 * @property Carbon|null $attached_at
 * @property Carbon $expires_at
 */
#[UseFactory(MediaUploadFactory::class)]
class MediaUpload extends Model
{
    /** @use HasFactory<MediaUploadFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['attached_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
