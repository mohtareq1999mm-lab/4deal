<?php

namespace Modules\Settings\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Translatable\HasTranslations;

/**
 * A fixed static page (Epic 8 D12): `about`, `contact` or `faq`. Markdown in `draft` and `published`.
 *
 * @property int $id
 * @property string $key
 * @property Carbon|null $published_at
 */
class StaticPage extends Model
{
    use HasTranslations;

    public const KEYS = ['about', 'contact', 'faq'];

    /** @var list<string> */
    public array $translatable = ['draft', 'published'];

    protected $fillable = ['key', 'draft', 'published', 'published_at'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }
}
