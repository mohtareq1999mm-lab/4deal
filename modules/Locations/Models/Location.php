<?php

namespace Modules\Locations\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Locations\Database\Factories\LocationFactory;
use Spatie\Translatable\HasTranslations;

/**
 * A governorate (no parent) or an area (its parent is a governorate). Name: Arabic required, English optional.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property int $position
 * @property Carbon|null $hidden_at
 */
#[UseFactory(LocationFactory::class)]
class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $fillable = ['parent_id', 'name', 'position', 'hidden_at'];

    protected function casts(): array
    {
        return ['hidden_at' => 'datetime'];
    }
}
