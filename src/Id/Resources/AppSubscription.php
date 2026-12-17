<?php

namespace Anikeen\Id\Resources;

use Anikeen\Support\Path;
use Anikeen\Id\Concerns\HasSubscriptionStatus;
use Anikeen\Id\Exceptions\ApiException;
use Anikeen\Id\Support\AppRequest;
use DateTimeInterface;
use InvalidArgumentException;
use JsonSerializable;

/**
 * A subscription managed by the app itself (client credentials), see AppSubscriptions.
 *
 * @property string $id
 * @property string $user_id
 * @property ?string $group
 * @property string $name
 * @property ?string $description
 * @property string $unit
 * @property float $price
 * @property ?float $monthly_cap net, at most this per calendar month (hour and day units)
 * @property ?float $expected_monthly_price gross estimate for a month (720 hours, at most the monthly cap)
 * @property ?string $predecessor_id the subscription this one replaced (a resize); they share the monthly cap
 * @property ?float $vat_rate
 * @property bool $active
 * @property bool $autorenew
 * @property bool $cancelled
 * @property ?string $status draft, trial, active, paused, cancelling, expired or cancelled, see status()
 * @property ?string $cancels_at when a scheduled cancellation takes effect
 * @property ?string $trial_ends_at
 * @property ?string $trial_payment_method required or optional with a trial (TrialPaymentMethod), null without
 * @property ?string $cancellation_reason why the billing cancelled it (CancellationReason), null otherwise
 * @property ?object $discount {label, percent_off, amount_off, duration, duration_in_periods, periods_remaining}; periods_remaining is null for `forever`, 0 once it ended
 * @property ?string $starts_at
 * @property ?string $ends_at
 * @property ?string $accounting_at
 * @property bool $is_past_due
 * @property int $failed_renewal_retries
 * @property ?array $payload
 * @property ?string $idempotency_key
 * @property ?string $checkout_session_id the checkout session the user confirms it in, if any
 * @property bool $charge_immediately prepaid: every period is charged before it starts and every upgrade before it applies
 * @property ?string $first_order_id the order that charges the first period (charge_immediately), once confirmed
 * @property ?string $renewal_order_id charge_immediately: the order of the next period until it is paid
 * @property ?string $change_order_id charge_immediately: the order of an upgrade until it is paid
 * @property ?object $scheduled_change {applies_at, product_id, name, description, unit, price, discount, created_at, first_period}: a change() for the period end;
 *                    first_period (setup|transfer) when it carries the renewal price after a dearer first period (scheduled by Anikeen ID, not cancellable)
 * @property ?string $product_id the service of the app's catalog it was sold from (null: inline)
 * @property ?string $coupon_id the coupon it was bought with
 * @property ?object $pricing how Anikeen ID computed the contract price of a catalog subscription:
 *                    {list_price, list_monthly_cap, price, monthly_cap, offer: ?{id, name, type,
 *                    amount}, reseller_discount: ?{id, family, percent}, coupon: ?{id, code, type,
 *                    amount}, first_period: ?{kind, list_price, price}, priced_at}; kept when the
 *                    catalog changes (no `floored`: the purchase price stays out of it)
 */
class AppSubscription implements JsonSerializable
{
    use HasSubscriptionStatus;

    /** change(): prorated, right away. */
    public const APPLY_NOW = 'now';

    /** change(): from the next period on (scheduled_change until then). */
    public const APPLY_PERIOD_END = 'period_end';

    public function __construct(protected object $data)
    {
    }

    public function __get(string $name): mixed
    {
        return $this->data->{$name} ?? null;
    }

    public function __isset(string $name): bool
    {
        return isset($this->data->{$name});
    }

    /**
     * Change a subscription (send only what changes). Before checkout everything can change;
     * afterwards only the description, which names what the customer pays for and is shown
     * on their bills, e.g. `$subscription->update(['description' => 'web-01.example.com'])`.
     * Prices of running subscriptions change with change().
     *
     * @throws ApiException
     */
    public function update(array $attributes): self
    {
        return $this->send('PUT', '', $attributes);
    }

    /**
     * Change a running subscription (send only what changes), like a plan change:
     *
     * - `apply: now`: prorated – the unused rest of the current period is credited at the rate it
     *   was billed at and charged at the new price on the user's open bill. A new unit starts a
     *   new, fully billed period now. A downgrade whose credit exceeds the open bill is refused
     *   (409 "credit_exceeds_bill"): schedule it for the period end instead.
     * - `apply: period_end`: nothing changes now; the subscription has `scheduled_change` and the
     *   next period is billed at the new values. A new scheduled change replaces the previous one.
     *
     * With `charge_immediately`, `now` charges the prorated difference at once and the change applies when it is
     * paid; a lower price (409 "credit_exceeds_bill") or another unit (422) only at the period end.
     *
     * During a free trial nothing was billed, so both just change what the trial ends in.
     * Webhook `subscription.updated` (with `data.previous_attributes`) when the change takes effect.
     *
     * A subscription sold from the catalog changes to another service with `product_id` (and
     * optionally `coupon_code`): its unit, the price Anikeen ID computes for the subscription's
     * customer and group, and its name unless one is sent. It can't take an inline unit or price
     * (422). A product with another monthly cap is a resize: create a new subscription with
     * `predecessor_id` instead (422 `monthly_cap_differs`).
     *
     * @param array{
     *     apply: string,
     *     product_id?: string,
     *     coupon_code?: null|string,
     *     price?: float|string,
     *     unit?: string,
     *     name?: string,
     *     description?: null|string,
     *     discount?: null|array{label: string, percent_off?: float|string, amount_off?: float|string, duration: string, duration_in_periods?: int}
     * } $attributes apply: self::APPLY_NOW or self::APPLY_PERIOD_END.
     *               unit: a recurring unit (hour, day, week, month, year).
     *               product_id: prohibits unit, price and discount; coupon_code only with it
     *               (keeping the subscription's coupon takes no new use).
     *               discount: replaces the discount from the next billed period on, null ends it;
     *               required with a new unit when the current one counts in periods or is an
     *               amount_off. Subscriptions with a monthly cap change only at the period end.
     *
     * @throws ApiException 409 "not_changeable" (not running: draft, paused, cancelling, …),
     *                      "proration_not_possible", "credit_exceeds_bill",
     *                      "billing_address_missing"; charge_immediately: 402 "payment_failed" (the old plan
     *                      stays), 402 "payment_requires_action" (with `confirmation_url`), 409
     *                      "payment_pending", each with `order_id`; 422 validation or, with product_id, a
     *                      PricingError code (isPricingError(), also `monthly_cap_differs`)
     */
    public function change(array $attributes): self
    {
        return $this->send('PUT', '/change', $attributes);
    }

    /**
     * Report metered usage of the subscription, e.g. a month's traffic. Anikeen ID bills it on the
     * user's open bill. Either with a meter product of the app's catalog (`product_id`, a service
     * with unit gigabyte or gibibyte: its list price minus the reseller discount of the
     * subscription's group) or inline with `unit` and `unit_price`.
     *
     * @param array{
     *     meter: string,
     *     period_start: string,
     *     period_end: string,
     *     quantity: float|int|string,
     *     idempotency_key: string,
     *     product_id?: string,
     *     unit?: string,
     *     unit_price?: float|string,
     *     description?: null|string
     * } $attributes The usage:
     *   - meter:           What was measured, e.g. server_traffic ([a-z0-9_.-], max. 64)
     *   - period_start/period_end: The measured period (ISO 8601; the end not in the future)
     *   - quantity:        Used units (more than 0, 4 decimals)
     *   - idempotency_key: The app's key for this usage (max. 255): a repeat returns the record
     *   - product_id:      A meter product (prohibits unit and unit_price)
     *   - unit/unit_price: gigabyte or gibibyte and the net price per unit, without product_id
     *   - description:     Shown on the bill (max. 255, optional)
     * @return object {id, subscription_id, meter, period_start, period_end, quantity, unit,
     *                unit_price, product_id, amount, description, idempotency_key, status,
     *                order_id, order_item_id, voided_at, created_at}
     *
     * @throws ApiException 422 validation or "product_not_metered"; 409 "not_started",
     *                      "period_before_subscription", "usage_already_recorded" (body() has
     *                      usage_record_id), "idempotency_key_conflict", "billing_address_missing"
     */
    public function recordUsage(array $attributes): object
    {
        return AppRequest::send('POST', Path::format('v1/client/subscriptions/%s/usage', $this->id), $attributes)->data;
    }

    /**
     * The subscription's usage records, newest period first.
     *
     * @param string|null $meter Only usage of this meter
     * @return list<object> each as recordUsage() returns it
     *
     * @throws ApiException
     */
    public function usageRecords(?string $meter = null): array
    {
        $records = [];
        $page = 1;

        do {
            $result = AppRequest::send('GET', Path::format('v1/client/subscriptions/%s/usage', $this->id), null, array_filter([
                'meter' => $meter,
                'per_page' => 100,
                'page' => $page,
            ], fn ($value) => $value !== null));
            array_push($records, ...$result->data);
            $lastPage = (int) ($result->meta->last_page ?? $page);
        } while ($page++ < $lastPage);

        return $records;
    }

    /**
     * Void a usage record while its order is still open.
     *
     * @throws ApiException 404 "usage_record_not_found", 409 "usage_already_charged"
     */
    public function voidUsage(string $recordId): object
    {
        return AppRequest::send('DELETE', Path::format('v1/client/subscriptions/%s/usage/%s', $this->id, $recordId))->data;
    }

    /**
     * Drop the change scheduled for the period end (nothing happens without one).
     *
     * @throws ApiException 409 "not_changeable" when it carries the renewal price after a dearer
     *                      first period (scheduled_change.first_period): schedule another product
     *                      instead
     */
    public function cancelScheduledChange(): self
    {
        return $this->send('DELETE', '/change');
    }

    /**
     * Activate the subscription and bill its first period.
     *
     * $startsAt (in the past) books a service that is already running, e.g. a domain registered
     * earlier: the first period runs from $startsAt, is billed now and renews when it ends.
     *
     * A $startsAt older than one period is refused ("period_already_ended") unless
     * $billElapsedPeriods is set: then the periods that have already ended are billed too, together
     * with the running one, as long as they come to at most $maxNetAmount (net, up to two
     * decimals) and $startsAt lies within the maximum age Anikeen ID accepts (about three years).
     * The lines land on the current month's collective order, which is charged on the 1st of the
     * next month. $billElapsedPeriods needs both $startsAt and $maxNetAmount.
     *
     * With `charge_immediately` the first period is charged now (off-session, on an order of its
     * own) and the subscription starts once that is paid: 402 "payment_failed" (declined, it stays
     * a draft) or "payment_requires_action" (the bank wants 3-D Secure: send the user to
     * `confirmation_url` from the error body). $startsAt / $billElapsedPeriods are refused (409
     * "charge_immediately_not_possible").
     *
     * @throws ApiException 402 "payment_failed", "payment_requires_action", 409 "payment_pending"
     *     (charge_immediately: still processing, it starts once paid),
     *     409 "already_active", "billing_address_missing", "period_already_ended",
     *     "elapsed_periods_not_allowed" (the elapsed periods can't be billed for this subscription),
     *     "elapsed_amount_exceeded" (they come to more than $maxNetAmount; the response body has
     *     the booked `net_amount`), …; 422 invalid input (e.g. a start older than the maximum age)
     * @throws InvalidArgumentException $billElapsedPeriods without $startsAt or $maxNetAmount
     */
    public function checkout(
        DateTimeInterface|string|null $startsAt = null,
        bool $billElapsedPeriods = false,
        float|string|null $maxNetAmount = null,
    ): self {
        if ($startsAt instanceof DateTimeInterface) {
            $startsAt = $startsAt->format(DateTimeInterface::ATOM);
        }

        if (!$billElapsedPeriods) {
            return $this->send('PUT', '/checkout', $startsAt === null ? null : ['starts_at' => $startsAt]);
        }

        if ($startsAt === null || $startsAt === '') {
            throw new InvalidArgumentException('Billing elapsed periods needs a start date ($startsAt).');
        }

        if ($maxNetAmount === null || $maxNetAmount === '') {
            throw new InvalidArgumentException('Billing elapsed periods needs a maximum net amount ($maxNetAmount).');
        }

        return $this->send('PUT', '/checkout', [
            'starts_at' => $startsAt,
            'bill_elapsed_periods' => true,
            // floats from calculations may carry binary noise (e.g. 59.970000000000006)
            'max_net_amount' => is_float($maxNetAmount) ? round($maxNetAmount, 2) : $maxNetAmount,
        ]);
    }

    /**
     * Cancel the subscription. With $refund (only within 14 days of its start), its not yet
     * charged usage is credited.
     *
     * @throws ApiException 409 "already_cancelled", 404 "subscription_not_found", …
     */
    public function revoke(bool $refund = false): self
    {
        return $this->send('PUT', '/revoke', ['refund' => $refund]);
    }

    /**
     * Stop renewing; the subscription expires when its paid period ends.
     *
     * @throws ApiException
     */
    public function pause(): self
    {
        return $this->send('PUT', '/pause');
    }

    /**
     * Renew again (an expired subscription starts a new period).
     *
     * @throws ApiException
     */
    public function resume(): self
    {
        return $this->send('PUT', '/resume');
    }

    /**
     * @throws ApiException
     */
    public function refresh(): self
    {
        return $this->send('GET', '');
    }

    public function toArray(): array
    {
        return (array) $this->data;
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @throws ApiException
     */
    private function send(string $method, string $action, ?array $payload = null): self
    {
        $this->data = AppRequest::send($method, Path::format('v1/client/subscriptions/%s', $this->id).$action, $payload)->data;

        return $this;
    }
}
