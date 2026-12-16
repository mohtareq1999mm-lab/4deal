<?php

namespace Modules\Payments\Repositories;

use Modules\Payments\Models\Invoice;

interface InvoiceRepository
{
    /**
     * Takes the next invoice number of the year under a lock on the year's counter row (D11). Call inside the
     * approval transaction: a rollback gives the number back.
     */
    public function nextSequence(int $year): int;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Invoice;
}
