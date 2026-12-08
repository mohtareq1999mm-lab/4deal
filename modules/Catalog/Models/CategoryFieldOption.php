<?php

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Catalog\Database\Factories\CategoryFieldOptionFactory;
use Spatie\Translatable\HasTranslations;

/**
 * One choice of a choice field. Name: Arabic required, English optional. Hidden, never deleted.
 *
 * @property int $id
 * @property int $category_field_id
 * @property int $position
 * @property Carbon|null $hidden_at
 */
#[UseFactory(CategoryFieldOptionFactory::class)]
class CategoryFieldOption extends Model
{
    /** @use HasFactory<CategoryFieldOptionFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $fillable = ['category_field_id', 'name', 'position', 'hidden_at'];

    protected function casts(): array
    {
        return ['hidden_at' => 'datetime'];
    }
}
