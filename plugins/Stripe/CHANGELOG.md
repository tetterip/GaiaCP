# Changelog

Every version of this plugin, newest first. The version is in `plugin.json`; it ships with GaiaCP.

## [1.2.1] - 2026-12-06

- Uses GaiaCP's shared checks of a payment notice (what is due, whether it can be paid, whether a taken payment still
  matches it) in place of its own copy. No change to how it works.

## [1.2.0] - 2026-11-24

- Stripe's fee of each card payment (its balance transaction) is stored on the payment, for Billing → Payments and the income reports; when Stripe can't tell it yet, it is asked again every hour for a week

## [1.1.0] - 2026-11-24

- Refunds and chargebacks: a refund made in Stripe's dashboard (`charge.refunded`) and a chargeback (`charge.dispute.created` / `closed`) of a payment GaiaCP took ring the bell and go in the activity log; nothing is changed on its own. Tick the three new events on the webhook endpoint (Settings → Stripe lists them)
- Refund payment can give a card payment back at Stripe (Give it back at Stripe now), recorded only once Stripe took the refund

## [1.0.9] - 2026-11-12

- Every hour it asks Stripe about the checkouts still open, so a payment is recorded even when the webhook never came and the client closed the page before coming back; an expired one is closed
- Notices in a three-decimal currency (BHD, JOD, KWD, OMR, TND) are sent to Stripe in thousandths: before, Stripe charged a tenth of the amount and the notice was recorded as paid
- Stripe's payment page opens in the client's language for every language GaiaCP ships (German, Spanish, French, Italian, Dutch, Polish, Brazilian Portuguese, Turkish too)

## [1.0.8] - 2026-11-07

- A webhook event is checked with the signing secret of its own mode (`livemode`), and a test-mode event never settles a live checkout (or the other way round), so a leaked test secret can't mark a live payment notice paid

## [1.0.7] - 2026-11-06

- Its times are stored in UTC like GaiaCP's (StoresTimesInUtc); the GaiaCP update converts the ones already kept

## [1.0.6] - 2026-11-06

- The hourly check for stuck Stripe checkouts is no longer skipped for a whole day after a run that was cut short (a server restart, for example)

## [1.0.5] - 2026-10-26

- Translated into German, Spanish, French, Italian, Dutch, Polish, Brazilian Portuguese and Turkish (machine translated)

## [1.0.4] - 2026-10-24

- Its settings page is under Settings → Billing (Settings regrouped)

## [1.0.3] - 2026-10-19

- A card payment whose recording stopped part way (the request was cut off) no longer stays "processing" unseen: after
  an hour it shows as an online payment to match by hand, in the bell and the daily summary

## [1.0.2] - 2026-10-16

- A payment notice in a currency Stripe takes in whole units (JPY and the like) does not offer Pay by card, since
  amounts here are in hundredths

## [1.0.1] - 2026-10-12

- Settings → Stripe now sits under Settings → Payment methods, in its list and in the menu, in place of its own card
- An On switch at the top of Settings → Stripe turns the plugin on or off (the same as Settings → Plugins), and the
  page stays open while it is off

## [1.0.0] - 2026-10-11

- Card payments with Stripe Checkout: a "Pay by card" button on unpaid payment notices in the client area opens
  Stripe's own payment page (no card details reach GaiaCP). The payment is recorded on the notice once Stripe confirms
  it, through its signed webhook or the client's return from Stripe, exactly once, renewing and unsuspending as a
  payment recorded by hand does. Settings → Stripe for the test and live keys, the webhook signing secrets and the
  mode; a payment that can't be recorded (the notice changed meanwhile) is listed in the admins' daily summary
