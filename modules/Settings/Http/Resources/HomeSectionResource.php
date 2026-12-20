<?php

namespace Modules\Settings\Http\Resources;

use App\Support\Time\BusinessTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Modules\Settings\Models\HomeSection;

/**
 * The Admin shape of a home section: both languages, the period as Cairo hours.
 *
 * @property HomeSection $resource
 */
class HomeSectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $section = $this->resource;
        $time = app(BusinessTime::class);

        return [
            'id' => $section->id,
            'type' => $section->type->value,
            'position' => $section->position,
            'is_hidden' => $section->is_hidden,
            'starts_at' => $section->starts_at === null ? null : $time->toCairoHour($section->starts_at),
            'ends_at' => $section->ends_at === null ? null : $time->toCairoHour($section->ends_at),
            'content' => ['ar' => $section->getTranslation('content', 'ar', false), 'en' => $section->getTranslation('content', 'en', false)],
            'link' => $section->link,
            'upload_id' => $section->media_upload_id,
            'image_url' => $section->mediaUpload === null ? null : Storage::disk('media')->url($section->mediaUpload->path),
            'category_ids' => $section->category_ids,
        ];
    }
}
