<?php

namespace Anikeen\Id\Enums;

/**
 * `fulfillment.stage` of an order with physical goods (and `data.stage` of
 * `order.fulfillment_updated`): where the delivery is, as the customer should see it. Anikeen ID
 * computes it, so every app shows the same. Orders without physical goods have no `fulfillment`.
 */
class FulfillmentStage
{
    /** Not paid yet (draft, pending). */
    const PLACED = 'placed';
    /** A payment attempt failed; it is retried. */
    const PAYMENT_FAILED = 'payment_failed';
    const PAID = 'paid';
    /** Collected shipping: the warehouse holds the goods until the order's `ship_after`. */
    const HELD = 'held';
    /** Units still come from the supplier (`backordered_units`). */
    const BACKORDERED = 'backordered';
    /** The order is in a pick list (only when the warehouse picks with lists; otherwise left out). */
    const PICKING = 'picking';
    /** Packed and stamped, waiting for the carrier (shipment `status` packed). */
    const PACKED = 'packed';
    /** At least one parcel is on its way, goods or other parcels still wait. */
    const PARTIALLY_SHIPPED = 'partially_shipped';
    /** Everything was handed to the carrier. */
    const SHIPPED = 'shipped';
    /** Reserved for carrier tracking (not sent yet). */
    const IN_TRANSIT = 'in_transit';
    /** Reserved for carrier tracking (not sent yet). */
    const DELIVERED = 'delivered';
    /** A parcel never arrived; its goods are shipped again or refunded. */
    const LOST = 'lost';
    const CANCELLED = 'cancelled';
    /** Cancelled with money given back, or everything cancelled before shipping. */
    const REFUNDED = 'refunded';
}
