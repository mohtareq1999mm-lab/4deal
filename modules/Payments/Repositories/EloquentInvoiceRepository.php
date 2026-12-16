<?php

namespace Modules\Payments\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Payments\Models\Invoice;
use Modules\Payments\Models\InvoiceCounter;

class EloquentInvoiceRepository implements InvoiceRepository
{
    public function nextSequence(int $year): int
    {
        // The first invoice of a year creates the row; a parallel insert waits for the other transaction.
        InvoiceCounter::query()->insertOrIgnore(['year' => $year, 'last_number' => 0]);

        $counter = InvoiceCounter::query()->lockForUpdate()->findOrFail($year);
        $counter->increment('last_number');

        return $counter->last_number;
    }

    public function create(array $attributes): Invoice
    {
        return Invoice::create($attributes);
    }

    public function find(int $id): ?Invoice
    {
        return Invoice::query()->find($id);
    }

    public function findForUpdate(int $id): ?Invoice
    {
        return Invoice::query()->lockForUpdate()->find($id);
    }

    public function findOwned(int $userId, int $id): ?Invoice
    {
        return Invoice::query()->where('user_id', $userId)->find($id);
    }

    public function paginateForUser(int $userId, int $perPage): LengthAwarePaginator
    {
        return Invoice::query()->where('user_id', $userId)->orderByDesc('id')->paginate($perPage);
    }

    public function update(Invoice $invoice, array $attributes): Invoice
    {
        $invoice->update($attributes);

        return $invoice;
    }
}
