<?php

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Catalog\Database\Factories\CategoryFactory;
use Spatie\Translatable\HasTranslations;

/**
 * A node of the category tree (ADR 0010). Name: Arabic required, English optional.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $image_path
 * @property int $position
 * @property Carbon|null $hidden_at
 * @property bool $restricted
 */
#[UseFactory(CategoryFactory::class)]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $fillable = ['parent_id', 'name', 'image_path', 'position', 'hidden_at', 'restricted'];

    protected function casts(): array
    {
        return ['hidden_at' => 'datetime', 'restricted' => 'boolean'];
    }
}
