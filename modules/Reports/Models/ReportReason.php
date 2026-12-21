<?php

namespace Modules\Reports\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Reports\Database\Factories\ReportReasonFactory;
use Spatie\Translatable\HasTranslations;

/**
 * A reason a user picks when reporting an ad (Epic 9 D16). Never deleted: the Admin deactivates it.
 *
 * @property int $id
 * @property int $position
 * @property bool $is_active
 */
#[UseFactory(ReportReasonFactory::class)]
class ReportReason extends Model
{
    /** @use HasFactory<ReportReasonFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
