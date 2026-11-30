<?php

namespace Anikeen\Id\Resources;

use Anikeen\Support\Path;
use Anikeen\Id\Concerns\HasBillable;
use Anikeen\Id\Concerns\HasParent;
use Throwable;

/**
 * @property string $id
 * @property string $number delivery note number, e.g. LS-2026-0001
 * @property string $order_id
 * @property null|string $carrier
 * @property null|string $tracking_number
 * @property null|string $tracking_url
 * @property array $items order_item_id, name, description, units
 * @property object $shipping_address
 * @property null|string $note
 * @property string $shipped_at
 * @property null|string $status (identity with the delivery status, else null) packed (waiting for the carrier, only with `shipments(includePacked: true)`), shipped or lost
 * @property null|string $handed_over_at when it was handed to the carrier
 * @property null|string $service how it travels (label bought in Anikeen ID): warensendung, brief, dhl_kleinpaket, dhl_paket; null otherwise
 * @property null|bool $trackable whether the customer can follow it at the carrier (never for warensendung)
 * @property null|string $lost_at marked lost: its goods are shipped again or refunded
 * @property null|object $tracking null while packed or lost, else: level (full: DHL; basic: Warensendung number with
 *                                 Deutsche Post's Basis-Sendungsverfolgung link, no delivery confirmation, not trackable; none), carrier, number and url,
 *                                 estimated_delivery_at (Y-m-d), contact_after (Y-m-d: without tracking, from when to
 *                                 offer "not arrived? write to us"), status, delivered_at, events (carrier tracking, not filled yet)
 */
class Shipment extends BaseResource
{
    use HasBillable;
    use HasParent;

    /**
     * The delivery note as PDF (binary string).
     *
     * @throws Throwable
     */
    public function deliveryNote(): string
    {
        $result = $this->billable->anikeenId()
            ->request('GET', Path::format('v1/orders/%s/shipments/%s/delivery-note', $this->order_id, $this->id));

        return (string) $result->response?->getBody();
    }
}
