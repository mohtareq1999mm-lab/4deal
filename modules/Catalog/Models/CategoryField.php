<?php

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Catalog\Database\Factories\CategoryFieldFactory;
use Spatie\Translatable\HasTranslations;

/**
 * One question of a category's form (E2-03). The type never changes after creation. A field is hidden, never deleted.
 *
 * @property int $id
 * @property int $category_id
 * @property int $field_type_id
 * @property bool $is_required
 * @property bool $is_filterable
 * @property bool $is_system
 * @property int $position
 * @property array<string, mixed>|null $settings
 * @property Carbon|null $hidden_at
 * @property-read FieldType $fieldType
 * @property-read Collection<int, CategoryFieldOption> $options
 */
#[UseFactory(CategoryFieldFactory::class)]
class CategoryField extends Model
{
    /** @use HasFactory<CategoryFieldFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['label', 'placeholder'];

    protected $fillable = ['category_id', 'field_type_id', 'label', 'placeholder', 'is_required', 'is_filterable', 'is_system', 'position', 'settings', 'hidden_at'];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'is_filterable' => 'boolean',
            'is_system' => 'boolean',
            'settings' => 'array',
            'hidden_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<FieldType, $this>
     */
    public function fieldType(): BelongsTo
    {
        return $this->belongsTo(FieldType::class);
    }

    /**
     * @return HasMany<CategoryFieldOption, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(CategoryFieldOption::class)->orderBy('position')->orderBy('id');
    }
}
