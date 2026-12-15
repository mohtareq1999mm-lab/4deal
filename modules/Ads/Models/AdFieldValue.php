<?php

namespace Modules\Ads\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One typed value of an ad (ADR 0011); the column used depends on the field type.
 *
 * @property int $id
 * @property int $ad_id
 * @property int $category_field_id
 * @property string|null $value_text
 * @property string|null $value_number
 * @property bool|null $value_boolean
 * @property Carbon|null $value_date
 * @property int|null $option_id
 */
class AdFieldValue extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['value_boolean' => 'boolean', 'value_date' => 'date'];
    }
}
