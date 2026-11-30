<?php

namespace Anikeen\Id\Resources;

use Anikeen\Support\Path;
use Anikeen\Id\Concerns\HasBillable;

class Invoices extends BaseCollection
{
    use HasBillable;

    /**
     * {@inheritDoc}
     */
    public function find(string $id): ?Invoice
    {
        return (new Invoice(fn() => $this->billable->anikeenId()
            ->request('GET', Path::format('v1/invoices/%s', $id))))
            ->setBillable($this->billable);
    }
}