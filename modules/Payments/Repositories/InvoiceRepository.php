<?php

namespace Modules\Payments\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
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

    public function find(int $id): ?Invoice;

    /**
     * Finds the invoice and locks its row until the transaction ends; call it inside a transaction.
     */
    public function findForUpdate(int $id): ?Invoice;

    public function findOwned(int $userId, int $id): ?Invoice;

    /**
     * The user's invoices, newest first.
     *
     * @return LengthAwarePaginator<int, Invoice>
     */
    public function paginateForUser(int $userId, int $perPage): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Invoice $invoice, array $attributes): Invoice;
}
