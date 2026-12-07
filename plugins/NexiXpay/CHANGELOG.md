# Changelog

Every version of this plugin, newest first. The version is in `plugin.json`; it ships with GaiaCP.

## [1.0.2] - 2026-12-06

- A payment made after the client pressed Cancel, or after a first card was declined, is recorded. Nexi's page stays
  open after either, so the client could still pay there, but GaiaCP had closed the payment and never read it again:
  the notice stayed unpaid. A cancelled or failed payment is now read again on Nexi's notification, when the client
  comes back and every hour for a day

## [1.0.1] - 2026-12-06

- Uses GaiaCP's shared checks of a payment notice (what is due, whether it can be paid, whether a taken payment still
  matches it) in place of its own copy. No change to how it works.

## [1.0.0] - 2026-11-12

- Card payments through Nexi XPay (the Nexi Payment Gateway API, for Alpha Bank merchants since mid-2022 and other
  Nexi acquiring customers): "Pay by card (Nexi)" on unpaid payment notices in the client area opens Nexi's own page.
  GaiaCP records the payment only after reading the order back from Nexi's API with the merchant's API key, and only
  if Nexi took the amount asked for, once. Every hour it asks Nexi about payments still waiting. Settings → Nexi XPay
  for the test and live API keys. The request and the order states follow Nexi's WooCommerce plugin (Nexi XPay 8.4.0,
  GPL-3.0)
