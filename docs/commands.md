# Commands

Every `php artisan gaiacp:` command, what it does and when the scheduler runs it. Production runs
`php artisan schedule:run` every minute from cron, which starts each of them at its time; all of them can also be run by
hand. A `--dry-run` shows what the command would do and changes nothing.

- `php artisan schedule:run`: the daily automation; production runs it every minute from cron
- `php artisan gaiacp:send-reminders --dry-run [--date=Y-m-d]`: preview the daily run (payment notices created and
  emailed, domain renewal notices)
- `php artisan gaiacp:suspend-overdue --dry-run [--date=Y-m-d]`: preview auto-suspension (Settings → Suspend hosting after)
- `php artisan gaiacp:terminate-scheduled --dry-run [--date=Y-m-d]`: preview services marked Auto-terminate at the end of
  the cycle (terminated once `next_due_date` is reached; they get no more payment notices)
- `php artisan gaiacp:cancel-unpaid-orders --dry-run [--date=Y-m-d]`: preview pending orders cancelled for being unpaid
  (Settings → Cancel unpaid orders after; never one with a payment or an item set up)
- `php artisan gaiacp:send-client-messages`: send the next emails of Clients → Messages to clients (every minute, Settings →
  Automation → Messages per minute; each recipient once)
- `php artisan gaiacp:compare-servers --dry-run`: what the nightly server comparison would report as new (Servers →
  Compare with the server; Settings → Automation)
- `php artisan gaiacp:daily-summary --dry-run`: what the admins' daily summary email would report, and to whom
- `php artisan gaiacp:retry-module-queue [--dry-run]`: retry the failed set ups, unsuspends and overdue suspensions of
  Services → Module queue (every 15 minutes, Settings → Automation → Retry failed actions times, then one bell)
- `php artisan gaiacp:health [--connections]`: the System health checks; fails when one is a problem
- `php artisan gaiacp:optimize`: cache config, routes and Filament's components (System health → Optimize now; on a live
  site the scheduler runs it within a minute when one is missing or .env changed, `GAIACP_AUTO_OPTIMIZE`)
- `php artisan gaiacp:disable-2fa <email>`: turn off two-factor authentication for an admin who lost their app and
  recovery codes
- `php artisan gaiacp:admin-ips [--clear]`: show, or empty after a lock-out, the addresses allowed to open /admin
  (Settings → Login security)
- `php artisan gaiacp:registrar-check <domain>`: read-only check of a registrar login
- `php artisan gaiacp:backup`: make a backup now and send it as Settings → Backups says (scheduled when enabled there)
- `php artisan gaiacp:restore <zip> [--password= --force --database=]`: put a backup back (database replaced, files
  written, APP_KEY set from a zip with a password, then `migrate`); admin guide → Keeping GaiaCP healthy
- `php artisan gaiacp:prune-logs`: delete module / email log rows older than Settings → Logging keeps them, files of
  closed tickets after Settings → Support's days and temporary uploads (`livewire-tmp`) older than a day, and cut `storage/logs/*.log` over 20 MB to their newest 10 MB (daily at 03:30; by hand: Settings → Logging → Clean up, `App\Support\LogCleanup`)
- `php artisan gaiacp:heartbeat [--dry-run]`: ping Settings → Automation → Ping URL (every 5 minutes; the failure URL when
  a daily job or the last backup failed), so an outside monitor alerts when cron stops
- `php artisan gaiacp:check-monitors`: read every linked server's status from its monitoring service (every 5 minutes)
- `php artisan gaiacp:check-load`: read each active server's CPU from its panel for the dashboard; the bell when one stays
  over Settings → Automation → CPU warning for 15 minutes (every 5 minutes)
- `php artisan gaiacp:sync-domains`: read every managed domain's expiry and nameservers (daily at 04:00)
- `php artisan gaiacp:sync-tld-costs [--dry-run]`: update the TLDs' registrar costs from registrars that list prices
  (Settings → Domains → Update registrar costs daily, at 04:15; never changes selling prices)
- `php artisan gaiacp:check-certificates [--dry-run]`: read SSL certificates waiting to be issued; reissue one ending inside
  a longer order, renew an order ending when the service is paid beyond it (hourly)
- `php artisan gaiacp:check-usage [--dry-run]`: warn hosting clients near their package's disk or bandwidth limit
  (Settings → Automation → Usage warning, daily at 06:00, once a month per account and kind)
- `php artisan gaiacp:close-tickets [--dry-run]`: close support tickets that waited on the client longer than Settings →
  Support → Close tickets after (daily at 07:00, Support Ticket Closed email)
- `php artisan gaiacp:lead-follow-ups [--dry-run]`: ring the bell for the open leads whose next contact day has come
  (daily at 08:00, once per contact day; the assigned admin, else everyone in Sales)
- `php artisan gaiacp:credit-affiliate-commissions [--dry-run --date=Y-m-d]`: add the affiliate commissions whose waiting
  days are over to the affiliates' credit (Settings → Affiliates, daily at 06:30)
- `php artisan gaiacp:expire-quotes [--dry-run]`: mark the sent quotes past their valid until date as Expired (daily at 00:20)
- `php artisan gaiacp:fetch-ticket-mail`: read the support mailbox (Email to ticket plugin, every minute): answers join
  their ticket, new emails open one
- `php artisan gaiacp:send-webhooks`: send the webhook deliveries that are due (Webhooks plugin, every minute; retries,
  then deletes old deliveries)
- `php artisan gaiacp:send-chat-messages`: post the queued Slack / Discord messages (chat plugins, every minute)
- `php artisan gaiacp:check-sites`: DNS and HTTPS of every active hosting account's domain (Site checks plugin, daily at 05:00)
- `php artisan gaiacp:check-plugin-catalogue`: read the plugin catalogue and ring the bell once per new version of an
  installed plugin (daily at 05:40; Settings → Plugins → Plugin catalogue, `docs/plugin-catalogue.md`)
- `php artisan gaiacp:import-whmcs --dry-run [--host= --database= --username= --password= --hash=] [--without=domain ...]`:
  import from a WHMCS database (only read); the dry run lists counts and problems and saves nothing
- `php artisan gaiacp:install [--no-interaction --db-connection= ... --admin-email=]`: set up a new install (same as `/install`)
- `php artisan gaiacp:update [--check]`: update to the latest release (backup first); `--check` only looks
- `php artisan gaiacp:usage-statistics [--dry-run --force]`: send the anonymous usage statistics when a super admin agreed
  (Settings → System → Usage statistics, `App\Support\UsageStatistics`; daily at 05:55, sends once a week; public totals at
  gaiacp.digital/stats, receiver in the gaiacp-website repo)
- `php artisan gaiacp:check-for-update`: ring the bell once per new GaiaCP release (daily at 05:50; also in the daily summary)
- `php artisan gaiacp:auto-update [--dry-run]`: install the latest release by itself when Settings → Updates → Install
  updates automatically is on and allows it (daily at the time set there, 03:45 by default); emails the super admins
- `php artisan gaiacp:check-install [version]`: check that this copy starts, is that version and has every migration
  run; the updater runs it in a fresh PHP process before an update comes out of maintenance mode
- `php artisan gaiacp:demo-reset [--rebuild]`: the public demo only (`GAIACP_DEMO=true`, `docs/demo-site.md`): put its
  made-up data (`DemoSeeder`) back; every `GAIACP_DEMO_RESET_MINUTES` from the scheduler
