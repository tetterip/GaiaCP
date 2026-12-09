# Changelog

Every version of this plugin, newest first. The version is in `plugin.json`; it ships with GaiaCP.

## [1.2.2] - 2026-12-09

- Coming back from PayPal, only the payment notice's own client is told how the payment went and taken to the notice;
  anyone else lands on the client area's home. The payment itself is still read from PayPal and recorded.

## [1.2.1] - 2026-12-06

- Uses GaiaCP's shared checks of a payment notice (what is due, whether it can be paid, whether a taken payment still
  matches it) in place of its own copy. No change to how it works.

## [1.2.0] - 2026-11-24

- PayPal's fee of each payment (`paypal_fee` of the capture) is stored on the payment, for Billing → Payments and the income reports

## [1.1.0] - 2026-11-24

- Refunds and disputes: a refund or reversal made at PayPal (`PAYMENT.CAPTURE.REFUNDED` / `REVERSED`) and a dispute (`CUSTOMER.DISPUTE.CREATED` / `UPDATED` / `RESOLVED`) of a payment GaiaCP took ring the bell and go in the activity log, after reading them from PayPal's API; nothing is changed on its own. Tick the new events on the app's webhook (Settings → PayPal lists them)
- Refund payment can give a PayPal payment back at PayPal (Give it back at PayPal now), recorded only once PayPal took the refund

## [1.0.3] - 2026-11-12

- Every hour it asks PayPal about the orders still waiting: an approved one whose client never came back is taken (if the notice still asks for that amount), and a payment that was clearing is recorded once completed, even when the webhook never came

## [1.0.2] - 2026-11-06

- Its times are stored in UTC like GaiaCP's (StoresTimesInUtc); the GaiaCP update converts the ones already kept

## [1.0.1] - 2026-11-06

- The hourly check for stuck PayPal orders is no longer skipped for a whole day after a run that was cut short (a server restart, for example)

## [1.0.0] - 2026-10-31

- Payments with PayPal: a "Pay with PayPal" button on unpaid payment notices in the client area opens PayPal's own
  page. GaiaCP takes the money only after checking that the notice still asks for that amount, and records the payment
  once PayPal confirms it (on the client's return, or through the webhook when the client closes the page or the payment
  clears later), exactly once. Settings → PayPal for the sandbox and live app keys and the mode
