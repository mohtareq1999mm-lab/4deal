<?php

namespace Modules\Ads\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A gallery image, a video file or a video link of an ad (ADR 0011). `category_field_id` is null for the gallery.
 *
 * @property int $id
 * @property int $ad_id
 * @property int|null $category_field_id
 * @property int|null $media_upload_id
 * @property string $kind
 * @property string|null $path
 * @property string|null $link
 * @property int $position
 * @property int|null $size
 * @property string|null $mime
 */
class AdMedia extends Model
{
    protected $table = 'ad_media';

    protected $guarded = [];
}
