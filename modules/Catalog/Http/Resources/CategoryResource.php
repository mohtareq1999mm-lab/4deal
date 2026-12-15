<?php

namespace Modules\Catalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Repositories\CategoryRepository;

/**
 * One category without its children (the tree endpoints return nodes with children).
 *
 * @property Category $resource
 */
class CategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'parent_id' => $this->resource->parent_id,
            'name' => ['ar' => (($text = $this->resource->getTranslation('name', 'ar', false)) === '' ? null : $text), 'en' => (($text = $this->resource->getTranslation('name', 'en', false)) === '' ? null : $text)],
            'image_url' => Storage::disk('media')->url($this->resource->image_path),
            'position' => $this->resource->position,
            'is_hidden' => $this->resource->hidden_at !== null,
            'is_restricted' => $this->resource->restricted,
            'is_hidden_by_parent' => app(CategoryRepository::class)->hasHiddenAncestor($this->resource),
        ];
    }
}
