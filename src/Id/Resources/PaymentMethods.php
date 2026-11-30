<?php

namespace Anikeen\Id\Resources;

use Anikeen\Support\Path;
use Anikeen\Id\Concerns\HasBillable;
use Throwable;

class PaymentMethods extends BaseCollection
{
    use HasBillable;

    /**
     * Check if current user has at least one payment method.
     *
     * @throws Throwable
     */
    public function hasPaymentMethod(): bool
    {
        return $this->result->count() > 0;
    }

    /**
     * Check if the current user has a default payment method.
     *
     * @throws Throwable
     */
    public function hasDefaultPaymentMethod(): bool
    {
        return $this->defaultPaymentMethod()?->id !== null;
    }

    /**
     * Get default payment method from the current user.
     *
     * @throws Throwable
     */
    public function defaultPaymentMethod(): PaymentMethod
    {
        if (!isset($this->defaultPaymentMethodCache)) {
            $this->defaultPaymentMethodCache = (new PaymentMethod(fn() => $this->billable->anikeenId()
                ->request('GET', 'v1/payment-methods/default')))
                ->setBillable($this->billable);
        }

        return $this->defaultPaymentMethodCache;
    }

    /**
     * Set the default payment method for the current user.
     *
     * @throws Throwable
     */
    public function setDefault(string $id): PaymentMethod
    {
        unset($this->defaultPaymentMethodCache);

        return (new PaymentMethod(fn() => $this->billable->anikeenId()
            ->request('PUT', Path::format('v1/payment-methods/%s/default', $id))))
            ->setBillable($this->billable);
    }

    /**
     * {@inheritDoc}
     *
     * @throws Throwable
     */
    public function find(string $id): ?PaymentMethod
    {
        return (new PaymentMethod(fn() => $this->billable->anikeenId()
            ->request('GET', Path::format('v1/payment-methods/%s', $id))))
            ->setBillable($this->billable);
    }
}
