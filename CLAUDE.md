# GaiaCP

Hosting billing and provisioning panel, a simplified WHMCS for a single operator or a small team.
Scope, out-of-scope list and build order are in `docs/features.md` (`README.md` has the short version); keep both
honest when features are added or dropped.

## Working in a session

- Cloud sessions are set up by `.claude/hooks/session-start.sh`: `composer install`, `.env` + key, SQLite
  `database/database.sqlite` migrated (seeded with demo data when new); `php artisan serve` then log in at `/admin` as
  admin@example.com / password. No npm step: nothing uses Vite. Project threads (several repositories) don't run the
  hook: when `vendor/` is missing, run `CLAUDE_CODE_REMOTE=true .claude/hooks/session-start.sh` once (about 30 s).
  Never a bare `composer install` first: the GitHub proxy refuses package zips, so it clones ~160 repositories
  (5+ minutes); `bin/composer-cache-from-git` fills the cache from shallow clones instead
- Tests: run the ones for what you changed (`php artisan test --filter=<TestName>`), plus `LocalesTest` after adding
  texts; the full suite (about 90 s) once before pushing, with `./vendor/bin/pint` and `composer analyse` (Larastan
  level 5, about a minute; `phpstan-baseline.neon` holds the older errors: fix a new one, never add it to the baseline;
  set `PAO_DISABLE=1` for its full output)
- CI also runs the suite on MySQL 8.4 and MariaDB 10.11 (and PHP 8.3 / 8.4 / 8.5). To try MariaDB locally:
  `DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_DATABASE=gaiacp_test DB_USERNAME=… DB_PASSWORD=… php artisan test`.
  A test that changes the schema or uses `DatabaseMigrations` must skip itself there, or the tests after it lose their tables
- Screenshots (before / after, light, dark, phone) only for bigger features or when asked, not for small UI tweaks
- Ask the maintainer before merging to `main`: the owner's staging deploys the `deploy` branch, which the Deploy
  branch workflow moves to each commit of `main` once its tests pass (a red `main` is not deployed, a green one is)
- Check `git remote -v` before pushing after a `composer install` (a failed source clone once rewrote `origin`)

## Stack

- Laravel 13, PHP **8.3+**, Filament 5; SQLite in development and tests, MySQL/MariaDB in production
- Admin panel at `/admin`, client area = a second Filament panel at the site root (`app/Filament/Client/`)
- Integrations (server panels, registrars, payments, captcha, sign-in, monitoring, themes) are plugins in `plugins/<Name>/`
- Timezone, date format and the country of new clients: Settings → General → Region (`App\Support\Region`, asked by the
  installer; new installs start in UTC, existing ones were pinned to Europe/Athens, `d/m/Y`, GR); languages: `en` and `el` ship, plus machine translations (`Translations::MACHINE_TRANSLATED`: de, es, fr, it, nl, pl, pt_BR, tr; give their `lang/<code>.json` new texts too), others are uploaded under Settings → Languages (kept in `storage/app/private/lang`)

## Project rules

- A new server panel, registrar, payment method or integration is a plugin; bundled plugins are never uninstallable,
  and disabling one keeps its data. Changing a plugin = bump its `plugin.json` version and add its CHANGELOG entry
- /admin keeps the GaiaCP brand; the company logo shows only in the client area, payment notices and client emails
- Secret settings are stored encrypted and never sent back to the browser (a blank field keeps them)
- Every Filament page and resource names its area through `LimitedToAdminArea` (`AdminAccessTest` checks it)
- New editable setting: default in `config/gaiacp.php` (or the plugin's `config.php`), key in `Settings::KEYS` (or the
  plugin's `settingKeys()`), and in `keys()` of exactly one `SettingsFormPage`
- Plugin API (`docs/plugin-api.md`, `App\Plugins\PluginApi`): a bundled plugin uses only classes in `STABLE` or
  `INTERNAL` (`PluginApiTest`); a breaking change to a `STABLE` class waits for a minor release, keeps the old way
  `@deprecated` where it can and gets a "Plugin API" line in CHANGELOG.md
- Admin-bound emails respect each admin's Receive system emails switch; a new daily command goes in
  `SchedulerMonitor::DAILY_COMMANDS`; a new API client adds `ModuleLogger::middleware()`
- A client-area feature updates the client guide in every language (`resources/docs/client-area/<locale>.md`, the machine
  translated ones too: one paragraph per line, and `LocalesTest` checks each file has every paragraph of `en.md`)
- An admin-facing feature updates its chapter of the admin guide (`docs/admin-guide/en/`, shown in System → Help;
  translated chapters under `docs/admin-guide/<locale>/` too)

## Where things are documented

Read the file for the area you are changing before you change it; don't read them all up front.

- `docs/architecture/stack.md`: admin and client panels (client area pages, orders, public cart, sign up, terms,
  maintenance mode), users and access levels, 2FA, password reset, login security and IP bans, proxies, captcha,
  branding, admin themes and dashboard, notifications bell, languages
- `docs/architecture/code-layout.md`: enums, actions, invoices (payment notices), reminders, reports, tax, Filament
  resources, backups, plugins and the plugin installer, Stripe, money and currencies, domain names, server monitoring,
  ΑΑΔΕ, system health, WHMCS import, debugging logs, keyboard shortcuts, the Settings cluster, settings storage, email
  templates, releases, installer, updates
- `docs/architecture/provisioning.md`: cPanel, Plesk, HestiaCP, registrars and TLD pricing, Email Notifications,
  easy.gr, servers (capacity, panel login, costs)
- `docs/admin-guide/`: the admin guide (how admins use the panel), also System → Help
- `docs/writing-plugins.md`: writing a plugin
- `docs/demo-site.md`: the public demo (`GAIACP_DEMO`, `App\Support\Demo`, the Demo plugin, resets, Plesk set-up)
- The maintainer's notes (preferences, decisions, what is untested) and the backlog are kept outside the repository

## Commands

- `php artisan test`: test suite (PHPUnit, in-memory SQLite)
- `./vendor/bin/pint`: code style (Laravel preset); run before committing
- `composer analyse`: static analysis (Larastan, `phpstan.neon`); CI fails on an error not in the baseline
- `php artisan migrate`: apply migrations. A released migration is never edited, merged into another or replaced by a
  schema dump: every install runs the same files in the same order, so an update only ever adds new ones
- `php artisan migrate:fresh --seed`: reset the dev database with demo data (admin@example.com / password)
- Every `gaiacp:` command (the daily jobs and their `--dry-run` previews, backups, install, update, imports) with what
  it does and when it runs: `docs/commands.md`. A new command gets its line there

## Domain rules

- **Payments are recorded, never charged by GaiaCP.** An admin records them by hand, or a payment plugin records what
  the gateway confirmed (redirect or hosted checkouts only: no card data, saved cards or automatic charges here); recording one
  advances the service's `next_due_date` by one billing cycle and unsuspends it if it was suspended for non-payment.
- **Payment notices are not invoices.** The `invoices` table holds payment notices (proformas, numbered
  `PF-2026-0001`); call them that in the UI and emails, never τιμολόγιο. Real invoices are optional (Settings → Invoices,
  `App\Invoicing`): `IssueInvoice` makes a `TaxInvoice` from a notice as `Invoice::settle()` marks it paid (one per
  notice, not for "Add funds"), numbered by `InvoiceNumbers` under a row lock (`invoice_series`, no gaps, next number
  only forward); a `TaxInvoice` and its items throw on update and delete. Transmission (myDATA, Peppol) is for plugins.
- **Times are stored in UTC, dates are days.** Models use `StoresTimesInUtc` (read back in the Region's timezone); a
  Carbon given to a query is converted to UTC, so compare time columns with a Carbon and give date columns
  (`due_date`, `next_due_date`) a date string or `whereOnDate()` (`Tests\GuardsDateColumns` fails otherwise); a time read
  without a model goes through `StoredTime::parse()`. Details in `docs/architecture/code-layout.md`.
- Money is stored as **integer cents** with an explicit currency (EUR is the base; others under Settings → Currencies);
  never floats. A service, its notices and payments stay in the currency it was created in.
- Every automated action (reminder sent, suspension, API call) is logged via `ActivityLog::record()`
  so the daily job can be audited and is **safe to re-run**: check state before acting, never act twice.
  Reminders are deduplicated by the unique `(service_id, due_date, kind)` key on `reminders`, payment notice emails
  by `invoices.emailed_at` and the unique `(invoice_id, kind)` key on `invoice_reminders`; a service's due date is on
  at most one notice that is not cancelled.
- A one-time service (`BillingCycle::OneTime`, other services only: `BillingCycle::optionsFor()`) is billed once:
  its due date never moves, and once set up and paid it is `Completed` (`Service::completeIfPaidOnce()`), which is
  not billable, so it gets no more notices, reminders or suspension. A quote's one-off lines are ordered as these.
- Renewals are anchored to the start date's day of month (`Service::anchorDay()`), so a service
  started on the 31st returns to the 31st after a short month.
- Clients: `name` is a read-only accessor (first + last); query, sort and search on `first_name` /
  `last_name`. The structured address is the registrant contact for domains. `renewal_reminders` and
  `overdue_notices` gate the two kinds of reminder (`Client::wantsReminder()`).
- Products only pre-fill a new service; the service keeps its own copy of price, cycle, server and package. A hosting
  product has several `servers` (`product_server`, same package on each); `Product::pickServer()` gives the least full
  active one (pending accounts count, full ones skipped, null when all are full), used by New order, the service form,
  `ClientOrder`, Complete order and `SetUpService` (for an item with no server yet). A product's
  `prices` JSON holds `{cycle: {enabled, price_cents, setup_cents}}` (`Product::priceFor()` / `setupFeeFor()`);
  `billing_cycle` is the default cycle. A product's `product_group_id` (Settings → Product groups) only groups it on the order
  pages and the public home page (`App\Support\OrderCatalogue`). `hidden` keeps it out of New order (`orderable()`), `retired` out of every
  picker (`selectable()`); a setup fee goes into the item's `first_payment_cents`. `client_visible` ("Show in client
  area", on by default) is copied to a new service (on without a product) and editable there; the client area shows
  only `Service::clientVisible()` (read-only, Maintenance included) and offers only `Product::clientOrderable()`, which
  leaves out types that are not `ServiceType::clientOrderable()` (Maintenance: an add-on only the admin sets up).
  `products.stock` (Quantity available, null = unlimited) drops by one per item in `PlaceOrder` (row lock; refused only
  with `inStockOnly`, i.e. client area / API) and comes back in `CancelOrder`; `client_limit` counts the client's
  services of it that are not cancelled / terminated, checked only by `ClientOrder::checkLimits()`.
  Product options (`ProductOptionGroup`, `App\Support\ProductOptions`) are kept on the service (`services.options`,
  with their price then) and already included in its `price_cents`.
  An add-on product (`products.addon`) is never ordered alone: `AddAddon` makes it a service with `parent_service_id`,
  the parent's cycle and due date, and `AddAddon::follow()` keeps its status with the parent's.
  `reseller` (hosting "Reseller account", copied to the service like `client_visible`) makes the account a reseller on
  panels that implement `ProvisionsResellers` (`docs/architecture/provisioning.md`).
  `ChangeProduct` (upgrade / downgrade) moves a service to another product of its type; its "charge the difference now"
  notice line (`fee = 'upgrade'`) is the one payment that leaves `next_due_date` where it is.
- Domains are services of type `domain` (billing, reminders, payments as usual) with a 1:1 `domains` row for the
  registrar side (`Service::domainDetails()` / `registration()`): chosen `registrar_id` (null = the TLD's
  registrar), `registration_type`, encrypted `epp_code`, `nameservers`, `expires_at` from sync. A domain's "Auto renew"
  is `!services.auto_terminate` (`Service::autoRenew()`), defaulting from Settings → Domains. The domain name
  stays `services.domain` and is also its label (no label of its own; `Service` fills it in). Sync never moves `next_due_date`. A payment renews only when the expiry, read from the registrar
  first (`DomainLifecycle::renewIfNeeded()`; unreadable = no renewal, Module queue), falls more than 7 days before the
  newly paid-through date, so a first payment after registering or an imported domain does not renew twice; tracked
  (`external`) domains are never renewed or synced.
- Orders (`orders`) group services: the items are the services themselves (`services.order_id`), created pending
  by `PlaceOrder`; `services.first_payment_cents` holds a domain's registration/transfer price when it differs
  from the renewal price. `CompleteOrder` activates domains, then hosting, then the rest, and is safe to re-run;
  its window (`ViewOrder`) picks each pending domain's registrar and hosting's server / package, stored first by
  `CompleteOrder::assign()` (pending items of that order only, active choices, logged `order.item_changed`).
  `services.auto_setup` (copied from the product's, `AutoSetup`) says when a pending item is set up: on order
  (`PlaceOrder`), on the first payment (`RecordPayment`, outside its transaction), on Complete order (default) or
  never. All of them go through `SetUpService`, which completes the order once nothing is pending.
- Provisioning is idempotent: `ServiceLifecycle` checks `accountState()` on the panel before acting. A pending service
  takes an account or domain that already exists only when it asked for it itself (`services.setup_request`) or an admin
  links it (`linkExisting`, `docs/architecture/provisioning.md`). A failed call logs `provisioning.failed`, leaves the
  service unchanged and throws `ProvisioningException`. The failed set ups, suspends, unsuspends, terminations and
  renewals wait in Services → Module queue (`App\Actions\ModuleQueue`). `RecordPayment` unsuspends outside its
  transaction, so a panel failure never loses the payment.
- Suspend / Unsuspend check the panel's `accountState()` whatever the stored status, since the status field can be
  edited by hand; the Account menu offers both on a hosting account with a server. `override_suspend_until` exempts
  a service from auto-suspension until that date.
- Records with history are not deleted: clients with services, servers with services and services
  with payments hide their Delete action. Terminate or cancel instead.
- A service's client is fixed once it leaves Pending; Move to another client (`TransferService`) changes it, taking its
  unpaid lines off the old client's notices. Payments keep the client who made them (`payments.client_id`).
- Server credentials and API tokens are stored **encrypted** (Laravel `encrypted` cast), never
  in plain columns or logs.
- Tests never hit real servers: `Tests\TestCase` calls `Http::preventStrayRequests()`; use the
  `Tests\FakesWhm` / `Tests\FakesPlesk` / `Tests\FakesHestia` / `Tests\FakesRegistrar` traits (in-memory panels) or `Http::fake()`.
- Service passwords are shown to the admin on the service form (revealable) but hidden from
  arrays/JSON; a blank field keeps the stored value.

## Conventions

- Every text in the panel goes through `__()` with the English text as the key; values go in as `:placeholders`
  (`__('Sent to :email', ['email' => $to])`), never by joining pieces; a count
  uses `trans_choice(':count server|:count servers', $n)`, never "server(s)". Filament labels (`->label()`, and the ones
  it makes from field names) are translated already (`translateLabel()` in `AppServiceProvider`); static titles and
  menu labels need `App\Filament\Concerns\Translates*` on the class. `LocalesTest` fails on untranslated text in
  `app/Filament` and on any text missing from `lang/el.json` (add new ones with `gaiacp:translations el --write`, then
  translate them). Activity log messages stay in English
  (shown translated through `App\Support\ActivityText`: a new or changed message of a shown event updates its template)

- Validate input with Form Requests; authorize every admin route (auth middleware).
- Keep panel/registrar API calls out of controllers: controllers call a service class,
  which calls the provisioner.
- Add a test with every feature or bug fix.
