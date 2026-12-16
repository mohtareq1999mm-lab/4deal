<?php

namespace Modules\Payments\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The last invoice number issued in a Cairo year.
 *
 * @property int $year
 * @property int $last_number
 */
class InvoiceCounter extends Model
{
    protected $primaryKey = 'year';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
