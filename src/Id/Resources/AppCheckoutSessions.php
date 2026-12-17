<?php

namespace Anikeen\Id\Resources;

use Anikeen\Support\Path;
use Anikeen\Id\Contracts\Billable;
use Anikeen\Id\Exceptions\ApiException;
use Anikeen\Id\Support\AppRequest;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Checkout sessions created with the app's own token (trusted apps, scope `subscriptions:client`):
 * several subscriptions of one user that the user confirms together on Anikeen ID, instead of the
 * app checking them out itself. For one user ($user->appCheckoutSessions()) or, to look sessions
 * up e.g. from a webhook, for all users (app(AnikeenId::class)->appCheckoutSessions()).
 * Nothing is requested until a method is called.
 */
class AppCheckoutSessions
{
    public function __construct(protected Billable|Model|null $billable = null)
    {
    }

    /**
     * Open a checkout session with new subscriptions (their attributes, like
     * AppSubscriptions::create()) and/or existing drafts of the app (`['id' => …]`).
     *
     * @param array{
     *     subscriptions: list<array{id: string}|array{
     *         group?: null|string,
     *         product_id?: null|string,
     *         coupon_code?: null|string,
     *         first_period?: null|string,
     *         name?: string,
     *         description?: null|string,
     *         unit?: string,
     *         price?: float|string,
     *         monthly_cap?: null|float|string,
     *         predecessor_id?: null|string,
     *         vat_rate?: float,
     *         payload?: null|array,
     *         ends_at?: null|string,
     *         trial_days?: null|int,
     *         trial_ends_at?: null|string,
     *         trial_once?: bool,
     *         trial_payment_method?: null|string,
     *         discount?: null|array{label: string, percent_off?: float|string, amount_off?: float|string, duration: string, duration_in_periods?: int},
     *         charge_immediately?: bool
     *     }>,
     *     return_url?: null|string,
     *     metadata?: null|array,
     *     idempotency_key?: null|string,
     *     withdrawal_waiver_required?: bool,
     *     user_id?: string
     * } $attributes return_url must share scheme, host and port with one of the app's redirect
     *               URIs; the user comes back to it with `status` and `checkout_session`. A
     *               repeated idempotency_key returns the first session instead of a new one.
     *               trial_days / trial_ends_at give a subscription a free trial from the user's
     *               confirmation on; trial_once is allowed on one subscription per group.
     *               trial_payment_method `optional`: the session can be confirmed without a
     *               payment method only if all of its subscriptions are such trials.
     *               discount: see AppSubscriptions::create(); the confirmation page shows it.
     *               product_id / coupon_code: a service of the app's catalog, priced by Anikeen ID
     *               (see AppSubscriptions::create()); a refused one answers 422 with a PricingError
     *               code and the field `subscriptions.<index>.product_id` or `.coupon_code`;
     *               first_period like AppSubscriptions::create().
     *               charge_immediately (see AppSubscriptions::create()): confirming charges the
     *               first periods of these subscriptions right away; the whole session starts
     *               (`checkout.completed`) only once that payment succeeded.
     *               All subscriptions of the session or none.
     *               withdrawal_waiver_required: consumers expressly request on the confirmation
     *               page that the subscriptions start before the withdrawal period ends and
     *               acknowledge the value compensation (§ 356 Abs. 4 / § 357a Abs. 2 BGB); stored
     *               and quoted in the confirmation, returned as `withdrawal_waiver`. Business
     *               customers (verified VAT ID) aren't asked.
     *
     * @throws ApiException 422 validation (e.g. return_url), 409 "idempotency_key_conflict"
     */
    public function create(array $attributes): AppCheckoutSession
    {
        if ($this->billable) {
            $attributes['user_id'] = (new AppSubscriptions($this->billable))->userId();
        } elseif (empty($attributes['user_id'])) {
            throw new InvalidArgumentException('A checkout session needs a user: use $user->appCheckoutSessions() or pass user_id.');
        }

        return new AppCheckoutSession(AppRequest::send('POST', 'v1/client/checkout-sessions', $attributes)->data);
    }

    /**
     * A session of the app; null when it doesn't exist (or belongs to another user).
     *
     * @throws ApiException
     */
    public function find(string $id): ?AppCheckoutSession
    {
        try {
            $session = new AppCheckoutSession(AppRequest::send('GET', Path::format('v1/client/checkout-sessions/%s', $id))->data);
        } catch (ApiException $e) {
            if ($e->isNotFound()) {
                return null;
            }

            throw $e;
        }

        return !$this->billable || $session->user_id === (new AppSubscriptions($this->billable))->userId() ? $session : null;
    }
}
