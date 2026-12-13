# Automation

Most of GaiaCP's work happens on its own, from the cron line that runs `php artisan schedule:run` every minute. If cron
stops, nothing is billed or reminded: the dashboard's Needs attention says so and the super admins' bell rings.
Settings → System → **System health** shows when cron last ran and when each daily job last ran.

Everything automatic is written to the **Activity log** (System → Activity log), and every job checks the current
state before it acts, so a job that runs twice, or again after a failure, never does the same thing twice.

## The daily run

At the time set in Settings → Billing → **Automation** → Daily run at (09:00 by default, in your timezone), GaiaCP:

1. creates the payment notices that are due (Settings → General → Create payment notices … days before) and emails
   them;
2. sends the payment reminders and overdue notices on their days (see [Billing](06-billing.md));
3. pays notices from client credit, when that is on;
4. sends the Upcoming Domain Renewal Notice, adds late fees to expired domains and renews free domains;
5. **suspends** hosting that is overdue by **Suspend hosting after** days (empty = never). Recording the payment
   unsuspends it. Suspended accounts stay until you terminate them. For **Hosting quarantine** days after the automatic
   suspension (30 by default, 0 = never) an account shows as **Quarantine** in the lists, like a domain that has
   expired but is still inside its TLD's grace days (30 when the TLD has none). Services → Hosting and Domains open
   on the active services and those in quarantine, soonest due first; the ones past it show under **All**;
6. **terminates** services set to end: a service with **Auto-terminate at the end of the cycle** (Automation section
   of the service) gets no more notices and is terminated on its next due date. For a domain this switch is shown as
   Auto renew off;
7. **cancels unpaid orders** after Cancel unpaid orders after days (empty = never);
8. emails the admins a **daily summary**: new and overdue payment notices, domain syncs that changed or failed,
   what is still in the module queue, and new versions of GaiaCP and of your plugins. On top it says whether anything
   needs you, with three figures (overdue, received yesterday, due in the next 7 days), a bar chart of the last 14
   days' payments and how old the overdue amount is. Nothing to report, no email.

The same page has **BCC every client email to** (a copy of each client email for your records), the **Price change
notice** days, the **Usage warning** share (hosting accounts near their disk or bandwidth limit get an email
suggesting a bigger package, once a month), the **CPU warning** share (the bell rings when a server's CPU stays at or
above it for 15 minutes, see [CPU on the dashboard](04-servers.md#cpu-on-the-dashboard)), how many **Messages to clients** go out a minute, and which admin emails
are sent (new order, new client, change requests, cancellation and upgrade requests).

## Other scheduled jobs

| When | What |
|---|---|
| Every minute | Queued messages to clients, webhooks, Slack / Discord / Telegram messages, the support mailbox |
| Every 15 minutes | Failed set ups, unsuspends and suspensions in the module queue tried again |
| Every 5 minutes | Server status from the monitoring service; each server's CPU from its panel; the heartbeat ping (Settings → Automation → Ping URL) |
| Hourly | SSL certificates, IP blacklists |
| 00:20 | Quotes past their date marked Expired |
| 03:30 | Old module and email log rows deleted (Settings → Logs → Logging) |
| 03:45 | A new GaiaCP release installed, when Settings → Updates → Install updates automatically is on (at the time set there) |
| 04:00 | Domains' expiry dates and nameservers read from the registrars |
| 04:15 | Registrar costs of the TLDs, when Settings → Domains → Update registrar costs daily is on |
| 04:30 | Servers compared with GaiaCP (when switched on) |
| 05:00 | Site checks |
| 05:40 | New versions of installed plugins in the plugin catalogue (also ones that need a newer GaiaCP), in the bell and the next daily summary |
| 05:50 | A new GaiaCP release, in the bell |
| 06:00 | Hosting usage warnings |
| 07:00 | Support tickets waiting on the client closed |
| 08:00 | Lead follow-ups in the bell |
| 17:00 | Exchange rates, when Settings → Automation → Update exchange rates daily is on |
| Settings → Backups | The backup, daily or weekly, when backups are on |

Backups run at the time set under Settings → System → Backups.

## Failed server and registrar actions (module queue)

When a server panel or registrar doesn't do what GaiaCP asked (the server was down, the login changed, the registrar
refused), the action waits in **Services → Module queue**: the client and service, the server or registrar, what it
was doing and the error. Nothing is lost: the order and the payment stay, and a pending service stays pending.

- Kept there: setting up a pending service (creating the hosting account, registering or transferring the domain,
  ordering the certificate), suspend, unsuspend, terminate and the domain renewal after a payment. Calls you make and
  see fail at once (password, nameservers, logging in to the panel) are not kept.
- **Retry** tries one again, **Retry all** every open one. **Mark resolved** sends nothing to the server: use it when
  you did it there by hand. Retrying a termination asks for your password, as Terminate does.
- Set ups, unsuspends and suspensions for non-payment are tried again by themselves every 15 minutes, as many times as
  Settings → Automation → **Retry failed actions** says (3; 0 = only by hand). When they still fail, the bell rings
  once. Terminations and domain renewals wait for you (a renewal reads the domain first, and renews only if it still
  expires before the date it is paid until).
- An item closes by itself when the same action works another way (Complete order, a button on the service, the daily
  run) or is no longer needed (the client paid, the service was terminated). The Resolved tab keeps the closed ones.
- The menu shows how many are open, and so do Needs attention on the dashboard and the daily summary.

## Previewing before it happens

From SSH you can see what a job would do, without doing it:

```
php artisan gaiacp:send-reminders --dry-run            # payment notices created and emailed, domain notices
php artisan gaiacp:suspend-overdue --dry-run           # hosting that would be suspended
php artisan gaiacp:terminate-scheduled --dry-run       # services that would be terminated
php artisan gaiacp:cancel-unpaid-orders --dry-run      # orders that would be cancelled
php artisan gaiacp:daily-summary --dry-run             # the admins' summary, and who gets it
php artisan gaiacp:retry-module-queue --dry-run        # module queue items that would be tried again now
```

Add `--date=2026-12-01` to the first four to see a day ahead.

## Notifications

GaiaCP tells you what needs you in several ways; pick the ones that suit you:

- **The bell** (top bar): new orders, payments by card, tickets and replies, servers down and up, failed panel and
  registrar calls, requests from clients and more. Each admin sees only the areas they can open and never their own
  actions; turn it off in Profile.
- **Push notifications**: the bell's notifications on your phone or computer (Profile → Push notifications).
- **System emails**: per admin, with Receive system emails on their user.
- **Slack**, **Discord** and **Telegram** (plugins from the plugin catalogue, Settings → Email & notifications): the events you pick posted to
  a channel or chat. The Telegram bot can also answer `/owed`, `/today`, `/tickets` and `/servers`.
- **Webhooks**: the same events as signed JSON to your own scripts, Zapier, Make or n8n; see
  [Plugins and integrations](13-plugins-and-integrations.md).

Next: [The client area](10-client-area.md).
