# Changelog

Every version of this plugin, newest first. The version is in `plugin.json`; it ships with GaiaCP.

## [1.0.4] - 2026-12-26

- Another gateway needs its API passwords typed again: the saved ones are used only with the gateway they were saved for

## [1.0.3] - 2026-12-06

- The hourly check also reads payments marked failed, for a day: a client whose first card was declined can pay with
  another on the gateway's page and close the browser, and that payment was only recorded if they came back

## [1.0.2] - 2026-12-06

- Uses GaiaCP's shared checks of a payment notice (what is due, whether it can be paid, whether a taken payment still
  matches it) in place of its own copy. No change to how it works.

## [1.0.1] - 2026-11-20

- The payment page's scripts carry the page's nonce, so they run under GaiaCP's Content-Security-Policy
- The payment session id is written into the page's script with `<`, `>`, `&` and quotes escaped, so no value could
  ever close the script

## [1.0.0] - 2026-11-12

- Card payments through Mastercard Gateway (Mastercard Payment Gateway Services, the hosted checkout many banks offer
  their merchants): "Pay by card" on unpaid payment notices in the client area opens the gateway's own payment page.
  GaiaCP records the payment only after reading the order back from the gateway's API with the merchant's API
  password, and only if it captured the amount asked for, once. Every hour it asks the gateway about payments still
  waiting. Settings → Mastercard Gateway for the gateway address and the test and live merchant details. The requests
  follow Fingent's WooCommerce plugin (Mastercard Gateway 1.5.4.1, Apache-2.0)
