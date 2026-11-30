<?php

namespace Anikeen\Id\Resources;

use Anikeen\Support\Path;
use Anikeen\Id\Concerns\HasBillable;
use Anikeen\Id\Concerns\HasParent;
use Throwable;

/**
 * @property string $id
 */
class OrderItem extends BaseResource
{
    use HasBillable;
    use HasParent;

    /**
     * Update given order item from given order.
     *
     * @deprecated Anikeen ID has no update of an order item (the endpoint always refused it and was
     *             removed, envoyr/anikeen-tasks#12): delete the item with delete() and add a new one
     *             (POST v1/orders/{order}/items). Calling it throws an ApiException
     *             (405). Will be removed in 4.0.
     * @param array<string, mixed> $attributes ignored by Anikeen ID
     * @throws Throwable
     */
    public function update(array $attributes = []): self
    {
        return (new self(fn() => $this->billable->anikeenId()
            ->request('PUT', Path::format('v1/orders/%s/items/%s', $this->parent->id, $this->id), $attributes)))
            ->setBillable($this->billable)
            ->setParent($this->parent);
    }

    /**
     * Delete given order item from given order.
     *
     * @throws Throwable
     */
    public function delete(): bool
    {
        return $this->billable->anikeenId()
            ->request('DELETE', Path::format('v1/orders/%s/items/%s', $this->parent->id, $this->id))->success();
    }
}