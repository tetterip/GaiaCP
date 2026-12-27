# Your business and email

Before you add clients, tell GaiaCP who you are and how to send email. All of it is under **Settings → General** and
**Settings → Email & notifications**.

## Company

Settings → Company holds your business name, email, phone, website, address, VAT number and tax office. Client emails
are sent from this name and address and signed with these details, and payment notices print them.

The **logo** (SVG, PNG or JPG, wide rather than tall) shows on the client area's login page and menu, on payment
notices and at the top of every client email. You can add a light version for dark mode and a square browser tab
icon. The admin panel keeps the GaiaCP logo: yours is for your clients.

## Region and languages

Settings → General → **Region** sets:

- the **timezone**: due dates, the daily run and every time shown follow it. Times are saved in UTC, so you can
  change it at any time: payments, tickets and the activity log already saved show in the new timezone, at the same
  moment as before;
- the **date format** used in tables and date pickers;
- the **country** new clients start in (phone numbers without a country code are read as that country's). Left empty, a client made without a country (by the API or an import) has none.

The same page has **Create payment notices … days before the due date** (14 by default, see
[Billing](06-billing.md)), the admin panel's default theme and the captcha (see
[Admins and security](12-admins-and-security.md)).

Settings → **Languages** picks the languages admins and clients can use and the default one. English and Greek ship
with GaiaCP, and so do German, Spanish, French, Italian, Dutch, Polish, Brazilian Portuguese and Turkish, marked
*machine translated* until someone who speaks them has checked them (corrections are welcome: upload them here, or
send them to the project). An install that existed before they shipped keeps offering only the languages it had: tick
the new ones here to offer them. Each admin picks a panel language in their profile; each client has an email language on the client form,
and every email to them goes out in it. To add another language, download its missing texts here, translate the
values in the file and upload it. Uploaded translations survive updates. With the AI assistant on, **Translate with
AI** (super admins) fills a language's missing texts for you, a batch every few seconds while the page stays open,
and saves them as uploaded translations; **Stop** ends it, and pressing it again later carries on.

## Mail

Settings → **Mail** sets how emails leave GaiaCP. Turn on **Send through an SMTP server** and fill in your mail
server (host, port, encryption, username, password), or leave it off to use the mailer in `.env`. **Send test email**
tries the values before you save them. Changing the mail server asks for your own password, and the super admins get an
email about it through the old server, since password resets go through it too. A new host needs its own password: the
saved one is used only with the server it was saved for.

**Send client emails in the background** (on) lets a page that emails a client, such as Record payment or a ticket
reply, go on without waiting for the mail server: the email follows within a minute, when cron runs. One the mail
server refuses is tried three times, then shows in the Email log and under Settings → Failed jobs, where **Retry**
sends it again. The daily run's emails are always sent at once.

The **header** and **footer** text wrap every client email (Markdown or HTML, with placeholders such as
`{$client_first_name}` and `{$company_name}`): a good place for your contact details.

**Email log** (Settings → Logs) lists every email sent, with its text, and the ones that failed with the reason. Look
there first when a client says they got nothing.

## Email templates

Settings → **Email templates** lists every email GaiaCP sends to clients, grouped as General, Billing, Hosting,
Domains, Support and so on. Each one says when it is sent. Open one to:

- switch it **on or off** (only a few are on in a new install: switch on the ones you want, such as Hosting Account
  Welcome Email and Order Confirmation);
- change its **subject** and **text** (Markdown or HTML), with the placeholders listed beside it: what each one fills in
  shows as typed, whatever characters it has;
- write it **per language**: pick the language at the top. A language without its own text uses the built-in one;
- **preview** it with sample values.

Emails that carry a password or a sign-in link are never shown in full in the logs or in the client's email history.

Admins get their own system emails (new orders, tickets, the daily summary, backups). Each admin can turn them off with
**Receive system emails** on their user (Settings → Admin users), and Settings → Automation turns the daily summary off
for everyone.

## Payment methods

Settings → **Payment methods** lists how clients can pay. Each method is a plugin with its own page:

- **Bank transfer**: your bank details, printed on every payment notice with its number as the reference for the
  transfer ("Reference for the transfer: PF-2026-0001"), so you can tell which notice a transfer pays.
- **Stripe**: card payments on Stripe's own Checkout page, from the client's unpaid payment notice. Fill in the test
  or live secret key and the webhook signing secret, and add the webhook address shown there in your Stripe dashboard.
  The payment is recorded once Stripe confirms it, never from the client's visit alone. If the webhook doesn't come
  (not set up, or blocked), GaiaCP asks Stripe every hour about the pages still open, so a payment is still recorded.
- **PayPal** (off until you switch it on): payments on PayPal's own page, with the client's PayPal balance or a card.
  Create an app in PayPal Developer → Apps & Credentials (one in Sandbox to try it, one in Live), fill in its client
  ID and secret, and add a webhook there with the address shown on Settings → PayPal. When the client approves, GaiaCP
  takes the money only if the notice still asks for that amount, and records it once PayPal confirms it. GaiaCP also
  asks PayPal every hour about the payments it is still waiting on, in case the webhook doesn't come.
- **Alpha Bank**, **Eurobank** and **Piraeus Bank** (from the plugin catalogue: install the one you need under
  Settings → System → Plugin catalogue, then switch it on): card payments on the bank's own
  page, for notices in euro (Piraeus Bank also takes a few other currencies, and IRIS). The client's email, address,
  city, postcode and country must be filled in, since the bank needs them for 3-D Secure. Alpha Bank and Eurobank go
  through Cardlink: fill in the merchant ID and shared secret from the bank's set-up email, and choose Test or Live
  (these are Cardlink accounts; merchants who signed with Alpha Bank after Nexi took over get Nexi XPay instead, a
  different system with its own plugin below). Piraeus Bank takes the merchant ID, acquirer ID, POS ID, username and password, and its page
  lists the addresses and the server's outgoing IP address to send the bank when you ask for an account. A payment is
  recorded only when the bank's answer is signed (with the shared secret, or for Piraeus with that payment's own
  ticket) and names the amount asked for. The banks have no way to be asked later: a payment the bank never answered
  (the client closed the page) is closed after two hours and named in the activity log, so check the bank's back office
  if a client says they paid. A Piraeus IRIS transfer the bank has not confirmed yet is listed in the daily summary for
  you to check and record by hand.
- **Nexi XPay** (off until you switch it on): card payments on Nexi's own page, through the Nexi Payment Gateway API.
  It is for Alpha Bank merchants who signed after Nexi took over (mid-2022) and other Nexi customers. Create an API key
  in Nexi's back office and fill it in for Test or Live; nothing else needs setting up at Nexi, since each payment
  tells Nexi where to send its result. Have Nexi capture payments at once (immediate accounting). GaiaCP records a
  payment only after reading the order back from Nexi with your key, and asks Nexi every hour about payments still
  waiting; one the client never finished closes after a day and is named in the activity log.
- **Mastercard Gateway** (off until you switch it on): card payments on the payment page of Mastercard Gateway (MPGS),
  which many banks give their merchants. Choose the gateway your bank's account is on (Europe, Asia Pacific, North
  America, or Custom for a bank's own address), fill in the test merchant ID (it starts with TEST) and its API password
  from the gateway's Merchant Administration, then the live ones once the bank switches the account on. "Name shown to
  clients" goes on the button, "Pay by card (name)": your bank's name, say. GaiaCP records a payment only after reading
  the order back from the gateway, and looks every hour for clients who closed the page; one never finished closes after
  a day.
- **IRIS** (from the plugin catalogue, off until you switch it on): payments by IRIS, Greece's instant bank payments, from the client's bank app.
  Fill in the payee, the IRIS number or alias your bank linked (VAT number, mobile or alias) and upload the fixed QR
  code your bank gave you. Unpaid notices in the client area get **Pay with IRIS**, which shows the QR code, the
  number, the amount and the notice number to write as the reason. IRIS has no connection for shops, so record each
  payment by hand with the IRIS method when it reaches your account. Once they have paid, the client can press
  **I've paid** in that window: nothing is recorded, but your bell rings, the admins with Receive system emails get an
  email (Settings → Automation → Payment claim email), and the notice shows **Client says paid** with the day. Check
  your account, then **Record payment** (IRIS is already picked) or **Reject claim**, after which the client can say so
  again. A claim does not hold off suspension.

When more than one method can take a notice, the client sees one **Pay online** button with the methods in its menu;
with only one, its own button. A method that is on but has no button yet (its keys or merchant details are missing)
shows **Not set up** on Settings → Payment methods.

Payments you record by hand can also be **Cash** or **Other**. Each client has a default payment method on their form.

## Tax

Settings → **Tax**: whether payment notices charge tax at all, whether your prices are entered **without tax** (added on
top) or **with tax** (already inside), and the rules: a rate for all countries and rates for single countries (the
client's country wins). Clients marked **Tax exempt** are never charged. A notice keeps the rate it was created with.

The **VIES VAT check** plugin (off by default) checks EU VAT numbers from the client form and can apply the **reverse
charge**: no tax for businesses in another EU country whose VAT number VIES found valid, with a note on the notice.

Next: [Products](03-products.md).
