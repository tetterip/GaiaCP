# Billing

GaiaCP bills per service. Each service has a **price**, a **billing cycle** and a **next due date**. Payment notices
tell the client what is owed; recording a payment moves the due date forward one cycle. That is the whole loop.

## Payment notices

A **payment notice** (a proforma, numbered `PF-2026-0001`) lists what a client owes on one due date. It is not a legal
invoice: issue those in your accounting software, or turn on [Invoices](#invoices). You find them under Billing → **Payment notices**, and on each
client's Payment notices tab, newest first, with buttons to show only the unpaid, paid, cancelled or overdue ones.

The daily run makes them for you:

1. **Create**: Settings → General → Create payment notices sets how many days before the due date (14 by default). The
   client gets one notice per due date with every service due that day, emailed as it is created.
2. **Remind**: on the days before the due date set in Settings → Automation (14, 7 and 1 by default) that come after
   it was emailed, an unpaid notice is sent again as a reminder.
3. **Overdue**: on the days after the due date (1, 7 and 14 by default), the first sends the First Payment Notice
   Overdue email and the later ones the Second.

Each email goes once: running the daily job again, or missing a day, never sends one twice; a missed day sends only the
most urgent one. Clients can switch off renewal reminders and overdue notices on their client form.

A new order gets its own notice at once, for the first payment of its items.

A notice's page shows its status, date and due date, the amount paid and the **Balance due** (the lines not paid yet),
and a **Payments** section: each payment with its date, the services it paid, the method, the reference and the amount
(an "Add funds" notice shows the amount paid into the client's balance). A reversed payment is no longer listed.

On a notice you can:

- **Record payment**: records every unpaid line at once.
- **Pay with credit**, when the client has credit that covers lines.
- **Send email**: sends it again (the Payment Notice Modified email).
- **Personal reminder** (with the AI assistant on): the reminder email, or the first overdue one once it is late,
  rewritten for how this client pays: lighter for one who is rarely late, firmer for one who often is. Read it, change
  it if you like and **Send** it.
- **Update client details**: a notice keeps the client's name, address and VAT details from the day it was issued;
  this takes the current ones, while it is unpaid.
- **Cancel** it.

To do one of these to several notices at once, tick them in the list (up to 100) and open **Bulk actions**:

- **Mark as paid**: records each unpaid notice as its Record payment would, with one date, method and (optional)
  reference for all of them.
- **Send reminder**: emails each unpaid notice now, with the email you pick; the default sends the payment reminder,
  or the first overdue email once the notice is past due.
- **Mark as unpaid**: reverses the payments of paid notices, as Reverse on the service's payment does: due dates go
  back, a payment from credit returns to the balance and an issued invoice gets a credit note. Only where every payment
  of the notice is still its service's latest and the due date is still the one it set; "Add funds" notices are left out.
- **Cancel**: cancels each unpaid notice, as Cancel does.

Before it runs, the window says how many of the picked notices it applies to and why the others are left out (for
example "not unpaid"); afterwards one message says how many were done, which were left out and any that failed with
their error. One failure never stops the others.

Ending a service (Terminate or Cancel) takes it off its open notices; a notice left empty is cancelled. So does
deleting a service that was never paid, or moving its due date by hand: the notice for the old date could no longer be
paid, and the daily run issues one for the new date. Cancelling a notice that is partly paid takes off only its unpaid
lines and closes it as paid for the rest, so that part keeps its invoice.

## Invoices

Settings → Billing → **Invoices** (off by default) makes GaiaCP issue an **invoice** for each payment notice paid from
then on: the notice stays the "what you owe" document, and once every line of it is
paid an invoice is issued with its own number, dated that day. Notices paid before invoices were on, and "Add funds"
notices, get none (the notices that credit pays do).

An invoice is a copy taken when it is issued: your company details from Settings → Company, the client's details from
the notice, its lines, tax and total. It is never changed or deleted. Find them under Billing → **Invoices** and on the
client's Invoices tab, each with its PDF; a paid
notice links to its invoice, and one without (paid before you turned invoices on) has **Issue invoice**.

The client gets the **Invoice Issued** email with the invoice as a PDF (switch it off under Email templates), finds it
in the client area under Billing → **Invoices** and on the paid notice. On an invoice's page, **Download PDF** and
**Send email** (sends it again). The page also shows its status (**Settled**, **Partly credited** or **Credited**), the
notice's due date, the **Payments** of its notice and its credit notes, each with its date, reason and amount.

- **Number format**: `{YEAR}`, `{MONTH}`, `{DAY}` and `{NUMBER}` (at least four digits), `INV-{YEAR}-{NUMBER}` by
  default. With `{YEAR}` in it, numbering starts again at 1 each year. Numbers have no gaps and are never given twice.
- **Next number**: where to continue from, for example after your previous system. It can only go up.
- **Credit note number format**: the same tags, `CN-{YEAR}-{NUMBER}` by default, in a series of its own.

### Credit notes

An invoice can only be undone by a **credit note**. On an invoice's page, **Issue credit note** credits the lines you
tick (all of them at first) with an optional reason; each line can be credited once. Reversing the payment of an
invoiced notice issues a credit note for the whole invoice by itself, and once the notice is paid again it gets a new
invoice. A credit note by itself records no refund: when you give money back, use **Refund** on the payment (see
Recording payments), which records the refund and issues the credit note for you.

Credit notes are listed with the invoices (filter **Type**), their totals negative, and have a PDF like an invoice; the
client sees them under Billing → **Invoices**. **Export CSV** on the Invoices list gives your accountant one row per
invoice or credit note in the current filters, with the client details printed on it.

Check with your accountant what an invoice and a credit note must show in your country.

## Recording payments

When a client pays by bank transfer or cash, record it:

- on the payment notice (**Record payment**), which pays all its lines;
- or on the service (**Record payment**), shown while something is owed. To take a payment ahead of time, use
  **Price → Record early payment**.

Other ways clients pay you without a gateway (a cheque, cash at the office, IRIS to a phone number, Revolut, Wise) go
under Settings → Payment methods → **Other ways to pay** (switch the plugin on first). Each has a name and instructions,
shown with the payment notices and their emails; `{number}` in them becomes the notice's number (the reference to
write) and `{amount}` its total. Pick the method when you record the payment. A method payments were recorded with
can only be switched off, so those payments keep its name.

Recording a payment moves the service's due date forward one cycle, renews a domain at its registrar, and unsuspends a
hosting account that was suspended for not paying. If the panel fails to unsuspend, the payment is still kept; use
Account → Unsuspend once the server answers.

The amount starts on what the payment notice asks for the cycle, with tax. If the client paid a different amount, type
what came in and choose what happens to the difference:

- **Less**: put it in the client's balance, so the notice still asks for the cycle and the balance pays it once the rest
  arrives; or give the difference as a **discount** on this cycle, a Discount line on the notice, so the notice and its
  invoice come to what was paid. The service's price stays as it is.
- **More**: pay the cycle and put the rest in the client's balance, or record the whole amount for the cycle.

The balance choices need Settings → Billing → Client credit switched on.

Entered one by mistake? The service's **Payments** tab has **Reverse** on the latest payment: it deletes it and sets
the due date back, takes off a discount it gave and takes out of the balance what it put in. Reversing never undoes a
domain renewal.

Billing → **Payments** lists every payment, by hand or by card. Payments with Stripe, PayPal or a bank's card page are recorded by
themselves once the provider confirms them, with what the provider kept of each in the **Provider fee** column (Stripe
and PayPal; the reports' Annual income adds a Provider fees column once there are any).

Gave money back? **Refund** on any payment in the service's Payments tab (or `POST /api/v1/payments/{id}/refund`, with an API key that has `payments.delete`)
records it as a payment of minus that amount on the day you choose, so income reports count it then, and issues a
credit note if an invoice was issued for it. Choose whether the money went back outside GaiaCP or into the client's
balance (a payment made from credit always goes back there). A payment made with Stripe or PayPal also offers **Give
it back at Stripe / PayPal now**: GaiaCP refunds it there first and records it only once the provider took it. For any
other way (bank transfer, a bank's card page) GaiaCP sends nothing: refund it there yourself. The due date and the
service stay as they are, so cancel or terminate the service if it ends. A one-time service whose payment you reverse
is owed again.

**Refunds and chargebacks at Stripe or PayPal.** When you give money back in Stripe's or PayPal's own dashboard, or a
client disputes a payment with their bank or PayPal (a chargeback), the bell rings and the activity log keeps a line;
the payment shows *Refunded at the provider*, *Chargeback open*, *Chargeback won* or *Chargeback lost* under its
reference. GaiaCP changes nothing on its own, since a chargeback is often won: answer it at the provider, and once it is
final use **Refund** (choose *Paid back outside GaiaCP*, the money is already back) and suspend or cancel the service
if it ends. A refund you made with Give it back at … rings no bell. This needs the refund and dispute events ticked on
the Stripe and PayPal webhooks (Settings → Stripe / PayPal list them).

## Billing cycles and due dates

Cycles run from monthly to triennially, plus **One time** for other services billed once. Renewals keep to the day of
the month the service started on: a service started on the 31st comes back to the 31st after a short month. A one-time
service's due date never moves; once it is set up and paid it is **Completed** and gets no more notices.

You can change a service's due date by hand on its form, for example to line it up with a domain's real expiry.
**Do not suspend until** (Automation section) keeps one service from being suspended until a date, when you have
agreed to wait.

## Client credit

Settings → Billing → **Client credit** (off by default) lets clients keep a balance. Clients with an active service
add funds in the client area through an "Add funds" notice, paid like any other; the balance then pays their notices, a
whole line at a time, by itself in the daily run or with **Pay with credit**. You add or take off credit on the client
page's **Credit** menu, with a reason the client sees in their credit history. The page sets the smallest and largest
deposit and the most a client may hold.

## Affiliates

Settings → Billing → **Affiliates** (off by default) runs an affiliate program. Clients join under **Affiliates** in
the client area (or you add one with **Add affiliate** under Billing → Affiliates) and get a link: the site's address
with `?ref=` and their code. A visitor who opens it keeps the code in a cookie for the days you set (the last link
opened wins); signing up within them makes them that affiliate's referred client, for good. A signed-in client, a
client you add yourself and the affiliate's own address are never referred. A visit counts once a day per address.
The visitor has to be able to sign up: keep **New clients can sign up** on (Settings → Client area), or the page warns
you that links earn nothing.

The first payment of each service of a referred client earns the affiliate a commission: the percentage you set (or the
affiliate's own) of what was paid without tax, in the affiliate's currency. Renewals and later payments earn nothing.
A commission waits the **Waiting days**: a refund or reversal of its payment in that time cancels it. After them the
daily run (`gaiacp:credit-affiliate-commissions`, 06:30) adds it to the affiliate's **credit**, which pays their own
notices. Each new commission rings the bell for admins with Sales.

Billing → Affiliates lists the affiliates with their visits, sign-ups, waiting and credited amounts. **Edit** gives one
their own commission or pauses them: a paused link counts nothing more and earns nothing new. **Commissions** lists
every commission, with **Add to credit now** and **Cancel** for the ones still waiting.

When a referred client signs up from an address the affiliate signed in from in the last 180 days, it may be the
affiliate's second account. Their commissions are **held**: they are never added to the credit by themselves and the
affiliate sees "We are checking it". The **Held for you** filter of Commissions lists them: add one to the credit if
you know it is another person (the same office or home, say), or cancel it.

A refund or reversal of the payment after its commission was added to the credit cancels the commission and takes the
amount back off the affiliate's credit. Credit never goes below zero: when part of it was already spent, only what is
left is taken, and the Activity log shows how much.

## Currencies

The base currency (EUR unless you chose another at install) is the one totals and reports use. Settings →
**Currencies** adds others with their format and rate: by hand or from the European Central Bank, daily if Settings →
Automation says so. Each client is billed in one currency, fixed once they have billing. Products and TLDs can have
their own prices in a currency or follow the rate. A service and its notices stay in the currency it was created in.

## Quotes

**Quotes** (in the main menu) are offers to a lead or a client. See [Orders and quotes](07-orders-and-quotes.md).

## Reports

Billing → **Reports**:

- **Annual income**, month by month against the year before; **Monthly transactions**, day by day.
- **Income by product** for a period.
- **Income forecast**: what active services bring in each month if every renewal is paid, after your servers' costs
  and the domains' registrar costs.
- **Server revenue**: accounts per server and what they bring in a month and a year (each price spread over its cycle),
  with the profit after the server's monthly cost. **Next N months** adds up the renewals actually due in that time, so
  it is rarely exactly the years × per year: a 2-year account can fall due twice, an overdue one is left out.
- **Domain profit** per TLD.
- **Domains** and **Services**: pick the fields, filter, and export to CSV.
- **Sales opportunities**: domains to transfer to you, domains without hosting and expired domains still within their
  grace days, each with an email to send. A domain counts as hosted when it is a hosting service's domain or any
  domain on an account of your cPanel or Plesk servers (addon, parked and alias domains too); the servers' lists are
  read every few hours.
- **Lead sources**: where your leads came from and how many became clients.

Every report exports to CSV.

Next: [Orders and quotes](07-orders-and-quotes.md).
