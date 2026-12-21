# Provisioning modules

How each server panel (cPanel, Plesk, HestiaCP, DirectAdmin, CyberPanel, Virtualmin, Enhance) and registrar (easy.gr, Enom, Namecheap, NameSilo, Openprovider, GoDaddy, ResellerClub, Email Notifications) plugin talks to its API. Read before touching one or adding a call.

Each server type and registrar is a plugin (`plugins/Cpanel`, `plugins/Plesk`, `plugins/Hestia`, `plugins/DirectAdmin`, `plugins/CyberPanel`, `plugins/Virtualmin`, `plugins/Enom`, `plugins/Namecheap`, `plugins/NameSilo`, `plugins/Openprovider`, `plugins/ResellerClub`; easy.gr, GoDaddy and Enhance come from the plugin catalogue) behind the interfaces in
`app/Provisioning/` (`ServerModule` → `HostingProvisioner`, `RegistrarModule` → `DomainRegistrar`) so the rest of the app
never calls a panel API directly.

**What is already there.** Setting up a pending service first looks whether its account or domain exists, so a retry
never makes a second one. What it finds counts as its own only when the service asked for it: `services.setup_request`
(`Service::askedFor()` / `rememberAsking()`, written just before `createAccount()` / `register()` / `transfer()`, the
keys `account:<server>:<username>:<domain>` and `domain:<registrar>:<name>`) says so. A definite refusal of the
registrar clears it (`forgetAsking()`), a lost connection keeps it, since the order may have gone through. Anything else
stops the set up (`rememberFinding()`, then a `ProvisioningException` for the Module queue), and the Account / Registrar
menu's window then shows "Use the account / domain that is already there" (`Service::foundThere()`): `create()` /
`activate()` with `linkExisting: true` link it unchanged (`account.linked`, `domain.linked`; no password change, no
welcome email, nothing asked of the registrar). An active or suspended service (Create on server after a move) takes
the account it finds, as before. A plugin whose panel has usernames apart from its accounts implements
`App\Provisioning\ChecksUsernames` (`usernameTaken()`), asked before creating. `UsernameGenerator::RESERVED` lists the
names no account gets (system and panel logins): the next free `name1`, `name2`… is used.

**Reseller accounts.** A hosting product or service with `reseller` on (the forms' "Reseller account", copied from
the product to a new service by `Service::booted()`, fixed once the service leaves Pending) is a reseller on its panel.
A panel that can do it implements `App\Provisioning\ProvisionsResellers` (`resellerPackages()` for the package
picker, `resellerPrivileges()` for `reseller_acl`, the WHM ACL list); its usual `HostingProvisioner` methods then check
`$service->reseller` and act on the reseller. `ServiceLifecycle::create()` refuses a reseller service on any other
panel. `ChangeProduct` moves only between products with the same `reseller`; a reseller takes the new product's
`reseller_acl`. Terminating a reseller removes every account it made, on all three panels. cPanel: `createacct` with
`reseller=1`, then `setupreseller` (`makeowner=1`) and `setacls` (`acllist`) at create and on every package change;
`suspendreseller` / `unsuspendreseller` / `terminatereseller` (`terminatereseller=1`); login = `create_user_session`
into `whostmgrd`; `listacls` for the lists. Plesk: `reseller add` (`gen-info` cname, pname, login, passwd, email; then
`plan-name` = the service's package, a reseller plan), no subscription; state / suspend / password through `reseller
get|set` with `gen-info` (hyphen, unlike `gen_info` of webspaces); plan change = `reseller-plan get` then `reseller
switch-subscription` with `plan-guid`; `reseller del`; usage and WordPress are not offered; `accounts()` adds the
resellers by login. DirectAdmin (admin login only): `ACCOUNT_RESELLER` (same fields as `ACCOUNT_USER`, `ip=shared`),
`MODIFY_RESELLER` (`action=package`), `PACKAGES_RESELLER`, `SHOW_RESELLERS` for state and `accounts()`; the rest as
for users. Request shapes follow `upmind/provision-provider-shared-hosting` (WHMv1, PleskOnyxRPC, DirectAdmin) and
`plesk/api-php-lib`, since the panels' docs are unreachable from the cloud; not tried on real servers yet.

- **cPanel:** WHM API 1 over HTTPS with an API token (`createacct`, `suspendacct`,
  `unsuspendacct`, `removeacct`, `changepackage`, `passwd`, `listaccts`, `create_user_session`, `accountsummary` +
  `showbw` + `uapi_cpanel` StatsBar for usage).
- **Plesk:** XML API (`/enterprise/control/agent.php`) for subscriptions and service plans (the REST API
  lacks them). Auth: `HTTP_AUTH_LOGIN`/`HTTP_AUTH_PASSWD`, or `KEY` (secret key) when the server's username
  is empty. One Plesk customer per client (external-id `gaiacp-client-<id>`), one subscription per hosting
  service keyed by its domain; `package` holds the service plan name. Change password sets the subscription's
  system user (`ftp_password`), and first the customer login (`customer set` `passwd`) when the customer's login is
  the service's username (the service that made it, as WHMCS's module does for the main service). Usage is
  `webspace get` with `gen_info` / `limits` / `stat` / `disk_usage`, plus `site get` (`parent-name`, `stat`) traffic
  of the subscription's other domains, which the subscription's own `stat` leaves out. A new subscription gets
  the server's "IP for new subscriptions" (`servers.shared_ip`) or its first shared IPv4, plus its first shared
  IPv6 from `ip get` (link-local `fe80::` skipped), as `ip_address` twice in `gen_setup` and `vrt_hst` (a list of
  plain values repeats the element in `PleskClient`); an IPv6 set as `shared_ip` is used alone.
  **The schema is order-sensitive**: `PleskClient` takes ordered arrays. Request shapes follow the official
  `plesk/api-php-lib` (its integration tests run against real Plesk); keep to them when adding calls.
- **HestiaCP** (`plugins/Hestia`): form POST to `/api/` (port 8083) with `cmd` = a `v-*` command and `arg1`…
  (`hestiacp/hestiacp` `web/api/index.php`). Empty server username = access key `ACCESS_KEY:SECRET_KEY` (sent as
  `access_key` / `secret_key`; failures carry a `Hestia-Exit-Code` header), else the admin user + password (failures
  are HTTP 200 text starting `Error:`). Exit code 3 = missing. One HestiaCP user per service (`v-add-user` then
  `v-add-domain`, user removed again if the domain fails); `v-list-user` gives state and usage (MB, "unlimited").
  No one-time login exists, so `loginUrl()` is the login page. A password starting with `/` is refused (HestiaCP
  reads `/tmp/…` passwords as files). Account → Free SSL (Let's Encrypt) (`App\Provisioning\IssuesFreeCertificates`,
  `ServiceLifecycle::issueFreeCertificate()`, logs `account.free_certificate`): `v-add-letsencrypt-domain USER DOMAIN
  ALIASES` for the service's web domain (else the user's first) with its `ALIAS` list from `v-list-web-domains`, then
  `USER DOMAIN '' yes` for its mail domain when `v-list-mail-domains` has it (a failure there keeps the website's);
  HestiaCP renews a certificate it already has
- **DirectAdmin** (`plugins/DirectAdmin`): legacy API `https://host:2222/CMD_API_<COMMAND>` with HTTP basic auth (the
  admin or a reseller, login key or password); POST forms for changes, GET for reads; replies URL-encoded
  (`list[]=…`, `error=1&text=…&details=…`; a `text/html` reply = wrong port or no API access). One DirectAdmin user per
  service: `ACCOUNT_USER` (`action=create`, `notify=no`, `ip` = the server's `shared_ip` else the login's first
  `SHOW_RESELLER_IPS`), `SELECT_USERS` (`dosuspend` / `dounsuspend`, as Blesta's module: the older `suspend` is a toggle; delete = `confirmed=Confirm&delete=yes`, `select0`),
  `MODIFY_USER` (`action=package`), `USER_PASSWD`, `PACKAGES_USER`; state = `SHOW_USERS` membership + `SHOW_USER_CONFIG`
  (`suspended`, `domain`); usage = `SHOW_USER_USAGE` against the config's limits (MB, "unlimited"). Request shapes
  follow DirectAdmin's example scripts, `omines/directadmin` / `mvdgeijn/directadmin` and Blesta's module. Log in =
  a one-time link from the JSON API (`POST /api/login` {username, password} → `loginURL`, the service's own login;
  the admin's when the server's token is a password), else the login page. The plugin implements `LimitsUsernameLength` (10), which `UsernameGenerator::maxLength()` and the
  service form honour
- **Proxmox VE** (`plugins/Proxmox`, off by default; VPS): REST API `https://host:8006/api2/json` with an API token
  (`Authorization: PVEAPIToken=<server username = token id>=<api_token = secret>`), form fields, answers `{"data": …}`,
  failures in the HTTP reason phrase (plus `errors` on a 400). Request shapes were checked against Proxmox's own API
  schema (`pve-docs` `api-viewer/apidata.js`); not tried on a real Proxmox yet. Calls that run as a task return a UPID
  that `ProxmoxClient::waitForTask()` follows (`/nodes/{node}/tasks/{upid}/status`, `Sleep` every 2 s, 15 min at most).
  The package is a KVM template's name (`packages()` = `/cluster/resources?type=vm` with `template`); `createAccount()`
  = `/cluster/nextid`, `qemu/{template}/clone` (`full=1`, on the template's node, optional `proxmox.storage`), `PUT
  config` (`ciuser`, `cipassword`, `ipconfig0`, `nameserver`, `tags`, `onboot`), a client user `<username>@pve` (`POST
  /access/users` + `PUT /access/acl` with `proxmox.client_role` on `/vms/<id>`), `status/start`; any failure after the
  clone deletes it again. The VPS is found by its tags (`gaiacp`, `gaiacp-user-<username>`, `gaiacp-suspended`), never
  by a stored id. Suspend = `status/stop` + user `enable=0` + the suspended tag; terminate = stop, `DELETE` with `purge`
  and `destroy-unreferenced-disks`, delete the user, free the address. Change package copies the new template's
  `cores` / `sockets` / `memory` and grows the boot disk (`resize`, `ProxmoxProvisioner::bootDisk()`). API tokens can't
  use `PUT /access/password`, so a new password replaces the client's user (and its ACL); it also goes to `cipassword`
  and, on a running VPS, to `agent/set-user-password` (best effort). IP pool: `proxmox_addresses` (`ProxmoxAddress::
  claim()` / `release()`, Settings → Proxmox → IP addresses); no rows for a server = `ip=dhcp`. It implements `DescribesMachine`: `machine()` = state, `maxcpu` / `maxmem` /
  `maxdisk`, pool addresses then `agent/network-get-interfaces` (no agent = none), shown by `HostingUsage` in place of
  usage (`ServiceLifecycle::machine()`, cached a minute) and sent in the VPS Welcome Email (`ClientMailer`).
  It implements `ControlsPower` (`isRunning()`, `power()` with `start` / `shutdown` / `reboot` / `stop`,
  `clientsControlPower()` = `proxmox.client_power`): `ServiceLifecycle::power()` (logged `account.power`), the admin's
  Account menu and the client's `HostingSelfService`. Login = the Proxmox web interface (no one-time login for another
  user); LXC containers are not supported
- **CyberPanel** (`plugins/CyberPanel`, off by default): shapes read from CyberPanel's source (`usmannasir/cyberpanel`
  `api/views.py`, `cloudAPI/`), not tried on a real server. Two APIs on port 8090, both JSON POSTs: `/api/<endpoint>`
  with `adminUser` / `adminPass` in the body (`cyberPanelVersion` takes `username` / `password`), each answering its own
  status key = 1 (`createWebSiteStatus`, `websiteStatus`, `websiteDeleteStatus` (2 = still deleting), `changePackage`,
  `changeStatus`, `deleteStatus`) or 0 with `error_message`; and `/cloudAPI/` (`serverUserName`, `controller`) with
  the login's API token from `/api/verifyConn` (`apiToken`, masked in the log; older CyberPanel: `Basic
  base64(user:password)`) in `Authorization`, which CyberPanel allows only for `admin`, so the server login must be
  `admin`. One website per service, owned by a CyberPanel user named after the service's username: `createWebsite`
  (owner created with it, `phpSelection` from Settings → CyberPanel, it finishes in the background; a user with that
  name must not exist yet: `ChecksUsernames` through `getUserInfo`, and the server's own login always counts as taken),
  `submitWebsiteStatus` (`Suspend` / `Unsuspend`), `deleteWebsite` then `submitUserDeletion` when the owner has no
  website left (CyberPanel may already have removed it: `getUserInfo` first), `changePackageAPI`, `changeUserPassAPI`
  (the CyberPanel login only, never the server's own), `listPackage`. State, `accounts()` and finding the website = cloud `fetchWebsites`
  (ten a page, `data` is a JSON string; `admin` = owner, `state` Active / Suspended); usage = cloud `fetchWebsiteData`
  (MB, a limit of 0 = unlimited). No one-time login: `cloudAPI/access` would put the owner's lasting token in a link,
  so `loginUrl()` is the login page
- **Virtualmin** (`plugins/Virtualmin`, off by default): the remote API `https://<host>:10000/virtual-server/remote.cgi`
  as the master administrator (basic auth; 401 / 403 = login refused), a form POST of `program`, `json=1` and the
  command's options (a flag such as `multiline` sent empty; passwords stay out of the URL, unlike Blesta's module, which
  sends a GET), answering `{status: success|failure, error, output | data}`. Calls as in Blesta's `module-virtualmin`
  (MIT): `create-domain` (domain, user, pass, plan, `features-from-plan`, email, desc), `disable-domain` (`why`),
  `enable-domain`, `delete-domain`, `modify-domain` (`apply-plan` / `pass`), `list-plans`. State, the domain to act on
  and usage = `list-domains --user <username> --toplevel --multiline` (fields lower case with underscores, each a list:
  `username`, `plan`, `disabled` only when disabled, `server_byte_quota_used` / `server_quota`, `bandwidth_byte_usage` /
  `bandwidth_byte_limit`, `databases_count` / `maximum_databases`, `databases_size`; sizes read as bytes or "1.5 GB",
  "Unlimited" = no limit; field names partly from memory, so missing ones give no number); `accounts()` =
  `list-domains --toplevel --multiline`. No one-time login: `loginUrl()` is the login page
- **Enhance** (`plugins/Enhance`, off by default): REST JSON to `https://<host>/api/…` with `Authorization: Bearer`
  <access token>; the server's username is the master organisation id. Lists are `{items: […]}`, new things `{id}`,
  errors `{code, detail}`. Each client = a customer org (`POST /orgs/{master}/customers` {name}, then `POST /logins?orgId=`
  {email, name, password} or the existing login of that email from `GET /logins`, then `POST /orgs/{org}/members`
  {loginId, roles: [Owner]}), kept in `enhance_customers` (server + client → org; one made elsewhere is found by the
  customers' `ownerEmail`). Each hosting service = `POST /orgs/{master}/customers/{org}/subscriptions` {planId} (package =
  plan name, `GET /orgs/{master}/plans`) + `POST /orgs/{org}/websites` {domain, subscriptionId} (the subscription is
  deleted again if this fails), kept in `enhance_accounts` (service → org, subscription, website; one made elsewhere is
  found by its website's domain). `PATCH /orgs/{org}/subscriptions/{id}` {isSuspended} / {planId}; terminate deletes the
  subscription's websites, then `DELETE …/subscriptions/{id}?force=true`. Password = `PUT /v2/logins/{loginId}/password`
  {newPassword} of the Owner member (as Blesta's module; `PATCH /logins/{loginId}` {password} on a 404 / 405), shared by
  the client's services there, whose stored passwords follow; each website's SSH password is set to it too (`POST
  /orgs/{org}/websites/{id}/ssh/password` {newPassword}, best effort, also after create). Client login
  = `GET /orgs/{org}/members/{memberId}/sso` (a JSON string). Usage = the subscription's `resources` (name, usage,
  total), read leniently. Paths follow the open-source WHMCS module (webdighost/enhance-whmcs) and Paymenter's
  extension and Blesta's Enhance module, since apidocs.enhance.com was unreachable; the usage call is a guess. Untested on a real
  server
- **Package sizes** (`App\Provisioning\DescribesPackages`, cPanel, Plesk, HestiaCP, Demo): `packageLimits()` gives each
  package's `PackageLimits` (disk, bandwidth in bytes; null = unlimited) for the package pickers
  (`PackageOptions::labels()`, cached 10 minutes). cPanel `listpkgs` QUOTA / BWLIMIT; Plesk `service-plan get` limits
  `disk_space` / `max_traffic`; HestiaCP `v-list-user-packages` DISK_QUOTA / BANDWIDTH. cPanel on a reseller login
  (`CpanelProvisioner::panelPackage()`): a package the server does not list as it is, but lists as
  `{login}_{package}`, is created / changed as that, so one product's `pyrgi` works on two resellers (as WHMCS did);
  Compare with the server counts `ttrpgr_pyrgi` as the same package as `pyrgi`.
- **CPU load** (`App\Provisioning\ReportsLoad`, every bundled panel): `load()` gives a `ServerLoad` (load average
  of the last 5 minutes where the panel gives it, cores when the panel says, or the share in use). cPanel `systemloadavg`; Plesk `server get stat`
  (`load_avg/l5` in hundredths, cores from "(N core(s))" in `other/cpu`); HestiaCP `v-list-sys-info` LOADAVERAGE;
  DirectAdmin `CMD_API_LOAD_AVERAGE`; CyberPanel cloud API `systemStatus` (`cpuOne`, `cores`); Virtualmin `info
  --search cpu` (100 − idle); Proxmox `GET /nodes` (online nodes' `cpu` weighted by `maxcpu`). `App\Monitoring\ServerLoadCheck`
  (gaiacp:check-load, every 5 minutes, calls kept out of the module log by `ModuleLogger::quietly()` unless they fail)
  stores `server_load_readings` (pruned after 2 days), fills `servers.cpu_cores` from the panel, and logs
  `server.cpu_high` (bell) after 3 readings at or over `automation.cpu_warning_percent`, `server.cpu_normal` when it
  drops (`servers.cpu_alerted_at`). `LoadHistory` draws the dashboard's bar. Untested on real servers
- **Domain list** (`App\Provisioning\ListsDomains`, cPanel and Plesk): `domains()` gives every domain the accounts
  serve, for Sales opportunities' "Domains without hosting" (`App\Support\HostedDomains`). cPanel WHM `get_domain_info`
  (main, addon, parked; `sub` left out), or, when the login may not call it, each account's UAPI
  `DomainInfo::list_domains`; Plesk `webspace get`, `site get` and `site-alias get`, each with an empty filter.
  Untested on real servers
- **Account list** (`App\Provisioning\ListsAccounts`, every panel): `accounts()` gives every hosting account as a
  `PanelAccount` (username, domain, package, suspended). cPanel `listaccts` with no search; Plesk `webspace get` with an
  empty filter (`gen_info`, `hosting` for the FTP login, `subscriptions` for the plan guid, named from `service-plan
  get`); HestiaCP `v-list-users` (the `system` package left out) and each user's first web domain; DirectAdmin
  `SHOW_USERS` and each one's `SHOW_USER_CONFIG`; CyberPanel one per website (an owner with two shows twice); Virtualmin one per top-level virtual server. Servers → Compare with the server (`CompareServerAccounts`,
  `Servers\Pages\CompareServer`) matches them to the server's hosting services by username, else by domain, and lists
  the ones only on the server (with the terminated / cancelled service they were, if any), the services missing there,
  and the differences (suspended on one side only, package, domain); pending services are left out. Reading changes
  nothing; each row has one-click fixes (`FixServerDifference`, confirmed first, logged): on the server through
  `ServiceLifecycle` (unsuspend, suspend, `applyPackage()`, create a missing account without the welcome email) or in
  GaiaCP only (mark suspended / active / terminated, take the server's package or domain; `service.synced_from_server`,
  no email). A running account billed nowhere can be suspended on the server (`server.account_suspended`); deleting
  one is never offered. The fixes read the server's values from the last reading (`#[Locked] $comparison`). Accounts only on the server are grouped: running and billed nowhere, suspended, billed on another server
  (a live service with that username or domain elsewhere: left behind after a move) and "Not billed on purpose"
  (`servers.ignored_accounts`, username => note, set on the page). "Add to GaiaCP" opens Services → New with
  `?server=&username=&domain=&package=&suspended=` filled in (`CreateService::afterFill()`, active or suspended, back to
  the comparison once saved). `gaiacp:compare-servers` (04:30, Settings → Automation → Compare servers nightly) runs
  it on every active server and logs `server.accounts_differ` (super admins' bell) only for what
  `CompareServerAccounts::problems()` finds that `servers.compare_alerted` (the last run's keys) didn't have
- **Module queue** (`App\Actions\ModuleQueue`, `module_queue` rows = `ModuleQueueItem`, Services → Module queue): every
  `provisioning.failed` with a service whose `event` is a pending service's set up (`account.created`,
  `domain.registered`, `domain.transfer_requested`, `ssl.ordered`), `account.suspended` (the reason kept in the
  properties), `account.unsuspended`, `account.terminated` or `domain.renewed` opens one item per service and action
  (`ModuleQueue::fromLog()`, from `ActivityLog`'s `created` hook; a second failure updates it). Calls an admin watches
  fail (password, nameservers, login, contacts…) are not queued. A success event of the same action (`DONE`) closes it
  as done; `stillNeeded()` closes the ones the service no longer needs (set up = still pending; a suspension for
  non-payment = still overdue and not exempt; renew = the known expiry more than 7 days before `next_due_date`), checked by `sweep()`
  on the page and the cron. Retry runs the action again (renew syncs first and renews only if still needed); the
  failure of a retry is logged with `properties.retry`, which the bell, `GaiaEvent` and Needs attention skip.
  `gaiacp:retry-module-queue` (every 15 minutes) retries set up, unsuspend and overdue suspensions
  (`retriesByItself()`) `RETRY_MINUTES` after their last try, `automation.module_retries` times (default 3, 0 = off),
  then logs `module_queue.gave_up` once (Services bell). Open items go in the daily summary and Needs attention
- **Quick shortcuts** (`App\Provisioning\OffersShortcuts`, cPanel and Plesk): `shortcuts()` (key => label, icon) and
  `shortcutUrl()`, a one-time sign-in to that page. cPanel: `create_user_session` with `app` = `Email_Accounts`,
  `Email_Forwarders`, `Email_AutoResponders`, `FileManager_Home`, `Database_MySQL`, `Database_phpMyAdmin`,
  `Domains_domains`, `Cron_Home`, `Stats_AWStats`, `Backups_Home`. Plesk: the customer's
  `create_session` URL + `&success_redirect_url=` `/smb/email-address/list`, `/smb/app/index`, `/smb/file-manager/list`,
  `/smb/database/list`, `/smb/statistics/details`, `/smb/user/list`. Names and paths follow WHMCS's modules, not yet
  tried on real panels. The client opens one through `services/{service}/panel-login?to=<key>` (an unknown key is a
  404 before any panel call); `ServiceLifecycle::loginUrl($service, $ip, $shortcut)` logs `account.panel_login` with
  "(shortcut: key)". HestiaCP, DirectAdmin, CyberPanel and Virtualmin have no one-time login, so no shortcuts
- **WordPress** (`App\Provisioning\ManagesWordPress`, cPanel and Plesk, Settings → Client area → Hosting → WordPress): WP Toolkit's
  REST API, the same `/v1/` on both (`App\Provisioning\WpToolkit` keeps the shared parts). Plesk: `PleskClient::wpToolkit()`,
  `https://host:8443/api/modules/wp-toolkit/v1/…` with HTTP Basic (or the secret key as `X-API-Key`). cPanel:
  `WhmClient::wpToolkit()`, first the account's own cPanel session (`create_user_session` `service=cpaneld`, its URL opened
  once without following the redirect; `https://host:2083/cpsess…/3rdparty/wpt/index.php/v1/…`, `cpsession` cookie), which
  sees only that account's sites; on a 401 / 403 (remembered a day, `cpanel-wpt-cpanel-denied:<server>:<user>`) a WHM
  session (`service=whostmgrd` for the token's user, `https://host:2087/cpsess…/cgi/wpt/index.php/v1/…`, `whostmgrsession`),
  which needs the `wp-toolkit` ACL (root, not a usual reseller) and sees every site. `GET installations` can list every
  site the login sees, so `WpToolkit::sitesOf()` keeps the account's main domain and its subdomains (by `domain.name`,
  carried as `WordPressSite::$domain`), Plesk keeps only the subscription's domain and the names `site get` lists under it,
  and `ServiceLifecycle::wordPressSites()` drops a subdomain that is another live service's domain on the same server;
  `POST installations/{id}/login` answers with a redirect to the signed-in
  dashboard (the module log masks `Location`); `POST installations` installs (WP Toolkit finishes in the background).
  `ServiceLifecycle::wordPressSites()` keeps the list 5 minutes (arrays), `wordPressLoginUrl()` reads it again and refuses a
  site not in it (logs `account.wordpress_login`), `installWordPress()` logs `account.wordpress_installed`. Client area:
  the hosting page's WordPress section (`App\Livewire\WordPressSites`, lazy; Install WordPress in its header,
  `HostingSelfService::installWordPress()`), `services/{service}/wordpress/{site}` (`WordPressLoginController`). Endpoint
  names from WP Toolkit's OpenAPI spec; not yet tried on real servers
- **Client area links in the panel** (`App\Provisioning\LinksClientArea`, cPanel only, Settings → Client area →
  Hosting, `client_area.panel_links`): `App\Support\PanelClientLinks::for()` builds the links (keys `notices`,
  `tickets`, `profile`, `upgrade`, `domain`; labels in the client's language, only what the client area offers; upgrade =
  the service page with `?action=requestUpgrade`). `ServiceLifecycle::linkClientArea()` (logs `account.client_links`) is
  run after `create()` (a failure is logged and never undoes the account), by Account → Add client area links and the
  Services bulk action. cPanel: WHM `create_integration_group` (`group_id` `gaiacp`, label = company name, per user),
  `create_integration_link` per link (`app` `gaiacp_<key>`, `implements` billing / support / customer_service, a random
  `token` and the service id as `subscriber_unique_id`, both required; no `autologin_token_url`, so cPanel opens `url`),
  `remove_integration_link` for the keys left out. Needs the "cpanel-integration" ACL on a reseller; parameter names from
  cPanel's OpenAPI docs, not yet tried on a real server
- **Registrars:** `registrars` rows (module, encrypted `credentials`, active, `is_default` = pre-selected for a new
  TLD), edited under Settings → Registrars (default nameservers under Settings → Domains). Prices are per TLD, not per
  registrar: `tlds` (`Tld`, Settings → Domain pricing, `TldResource`: register / transfer / renew cents for each of
  `Tld::YEARS` = 1-3, null = not offered; grace / redemption fees; `registrar_id` = preferred registrar; `costs` =
  the registrar's charge per price column, base currency, `costCents()` / `marginCents()`, used by Income forecast's
  Domain costs (`IncomeForecast`) and Reports → Domain profit (`byTld()`)). New orders
  pre-select it (`domains.registrar_id`, the admin can change it) and offer only priced terms (`Tld::terms()`).
  `Registrar::forDomain()` = the TLD's preferred registrar (`Tld::match()`, longest TLD match, from the TLD table read once per request: `App\Support\TldLookup`) while active; `RegistrarFactory` builds the
  `DomainRegistrar` from the account's module (`PluginManager::enabledRegistrarModule()`). Only `DomainLifecycle` calls a registrar; `RecordPayment` renews an
  active/suspended yearly domain through it, outside the transaction (a failure keeps the payment), with
  `renewIfNeeded()`: it reads the expiry at the registrar first and renews only if it ends more than
  `EXPIRY_TOLERANCE_DAYS` (7) before the new `next_due_date` (`domain.renew_skipped` otherwise); an unreadable expiry
  renews nothing and is logged as a failed `domain.renewed`, so it waits in the Module queue.
- **TLD import and cost sync** (`App\Actions\ImportTldPrices`): a `DomainRegistrar` implementing `ListsTldPrices`
  returns `TldPrice`s (easy.gr action 33 for every TLD at its shortest term, EUR; Enom `PE_GetProductPrice` per TLD
  and ProductType 10/16/19, 1 year, USD). Settings → Domain pricing → Import from registrar (`ImportTldPricesAction`,
  a two-step wizard; replies cached 15 minutes as plain arrays) stores costs and, for new TLDs (or when asked), prices
  = cost + % + fixed, rounded; `gaiacp:sync-tld-costs` (04:15, `domains.sync_costs`) only updates costs of each
  registrar's preferred TLDs and logs `tld.selling_at_loss` (bell) for TLDs that newly sell at a loss.
- **Email Notifications** (`plugins/EmailRegistrar`, module `email`, account created by the `tlds` migration, no
  login): for TLDs with no integrated registrar. Its module is a `ManualRegistrar` (`Registrar::isManual()`): every
  call emails the admins (`RegistrarRequestMail`, active admins with system emails on and Services access; none
  emailed = `ProvisioningException`, so nothing is marked done) and books nothing. `DomainLifecycle::readsRegistrar()`
  is false for it: no sync (`gaiacp:sync-domains` skips it), no admin EPP action, and `eppCode()` returns null (the
  client is told the code will be emailed)
- **easy.gr** (`plugins/EasyGr`, a plugin catalogue plugin kept in the gaiacp-plugins repository), ported from its WHMCS module: form POST to `https://api.easy.gr` with `username`,
  `password` and a numeric `action` (1 EPP, 2/3 get/save nameservers, 4 register, 5 renew, 11 transfer,
  19 sync/expiry); replies `done` 1 ok / 0 with `errors` / 3 registry down. Keep the module's field names.
  TLS is verified by default (the module disables it; don't); `registrars.verify_tls` is a per-account escape
  hatch for a broken API certificate, like `servers.verify_tls`.
- **Enom** (`plugins/Enom`, module `enom`; credentials `uid`, `password` = the API token, `test_mode`): form POST to
  `https://reseller.enom.com/interface.asp` (`resellertest.enom.com` in test mode) with `uid`, `pw`, `command` and
  `responsetype=xml`; replies `<interface-response>` with `ErrCount` 0, or the errors in `<errors><Err1>…`. A domain
  goes as `SLD` (first label) + `TLD` (the rest). Commands: `Purchase` (NS1..NS12 or `UseDNS=default`, contacts with
  the prefixes Registrant / Admin / Tech / AuxBilling; a company adds OrganizationName, JobTitle "N/A" and Fax),
  `Extend` (an expired domain: `UpdateExpiredDomains` with `DomainName`, as Enom's Blesta module), `TP_CreateOrder`
  (Autoverification, `AuthInfo1`, `UseContacts=0`), `GetDomainInfo` (status/expiration,
  US date order), `GetDNS` / `ModifyNS`, `SynchAuthInfo` (EmailEPP). Built from open-source Enom modules, since
  Enom's docs were unreachable, and checked against Enom's Blesta module (which sends GET; POST is kept); not tried
  against Enom yet. `pw` and the EPP code are masked in the module log.
- **Namecheap** (`plugins/Namecheap`, module `namecheap`; credentials `username`, `api_key`, `client_ip`, `sandbox`):
  form POST to `https://api.namecheap.com/xml.response` (`api.sandbox.namecheap.com`) with `ApiUser` = `UserName`,
  `ApiKey`, `ClientIp` (optional; else 10.11.12.13, as Namecheap's WHMCS module) and `Command`; the EPP code as
  `base64:` + base64, as that module sends it; replies `<ApiResponse Status="OK">` with `<CommandResponse>`, or `ERROR` with
  `<Errors><Error>`. Commands `namecheap.domains.check` (a premium name counts as taken), `create` (four contact
  prefixes as Enom's, free WhoisGuard added, off), `transfer.create`, `renew`, `getInfo` (`DomainDetails/ExpiredDate`,
  m/d/Y), `dns.getList` / `setCustom` / `setDefault` (SLD + TLD), `getContacts` / `setContacts` (all four at once),
  `ns.create` / `update` / `delete`, `getRegistrarLock` / `setRegistrarLock`, `users.getPricing` (one call,
  `ProductCategory=DOMAINS`, its register / renew / transfer categories, the 1-year `YourPrice`, every TLD, as
  Namecheap's Blesta module). No EPP code command: `eppCode()` throws with where to find it.
- **NameSilo** (`plugins/NameSilo`, module `namesilo`; credentials `api_key`, `sandbox`): GET
  `https://www.namesilo.com/api/<operation>` (`ote.namesilo.com`) with `version=1`, `type=xml`, `key`; reply
  `<namesilo><reply><code>` 300-302 = done, else the error in `detail`. Operations `checkRegisterAvailability`,
  `registerDomain` / `transferDomain` (fn, ln, ad, cy, st, zp, ct, em, cp = company, ph = the national number in
  digits, the last ten for US / CA, as NameSilo's Blesta module;
  `private=1`, `auto_renew=0`), `renewDomain`, `getDomainInfo` (expires Y-m-d, nameservers, lock, contact_ids),
  `changeNameServers` (ns1..ns13), `retrieveAuthCode` (emailed: `EmailsEppCode`), `contactList` / `contactAdd` +
  `contactDomainAssociate` (a changed contact is a new record, as one may serve other domains), `add` / `modify` /
  `deleteRegisteredNameServer` (host label without the domain), `domainLock` / `domainUnlock`, `getPrices` (every TLD).
- **Openprovider** (`plugins/Openprovider`, module `openprovider`; credentials `username`, `password`, `sandbox`): REST
  `https://api.openprovider.eu/v1` (sandbox `https://api.sandbox.openprovider.nl/v1`), `POST /auth/login` for a bearer
  token kept per client object; replies `{code: 0, data}` or a code with `desc`. A domain is found with `GET /domains`
  (`full_name`) for its `id`; then `POST /domains/{id}/renew`, `PUT /domains/{id}`
  (nameservers, `is_locked`, contact handles), `GET /domains/{id}` for its `auth_code` (else `POST /domains/{id}/authcode/reset`). Registering or transferring first makes
  the client a customer (`POST /customers`: street and number apart, phone as +CC / 3-digit area / number) used for all
  four handles; `autorenew` off; no nameservers = `ns_group` dns-openprovider. Saving contacts makes new handles.
  `POST` / `PUT` / `DELETE /dns/nameservers` for private nameservers, `GET /tlds?with_price=true` (every TLD;
  reseller price, else product price) for costs. Token, password and EPP code are masked in the log.
- **GoDaddy** (`plugins/GoDaddy`, module `godaddy`; credentials `api_key`, `api_secret`, `shopper_id`, `test_mode`): v1
  REST at `https://api.godaddy.com` (`api.ote-godaddy.com`) with `Authorization: sso-key KEY:SECRET` and `X-Shopper-Id`
  when set; errors `{code, message, fields}`. `GET /v1/domains/available`, `GET /v1/domains/agreements` (keys for the
  `consent` block: agreedBy = request IP, agreedAt = now UTC), `POST /v1/domains/purchase` (four `contact*` with
  `addressMailing`, privacy and renewAuto off), `POST /v1/domains/{domain}/transfer` and `/renew`, `GET /v1/domains/{domain}`
  (expires, nameServers, locked, authCode, contacts), `PATCH /v1/domains/{domain}` and `/contacts`. No private
  nameservers (v2 customer API) and no price list.
- **ResellerClub** (`plugins/ResellerClub`, module `resellerclub`; credentials `reseller_id`, `api_key`, `test_mode`):
  `https://httpapi.com/api/<call>.json` (`test.httpapi.com`) with `auth-userid` + `api-key`, GET for reads and form POST
  for changes, lists as the same name repeated (`ResellerClubClient::encode()`). `domains/details-by-name` (options=All:
  endtime, ns1.., domsecret, orderstatus transferlock, contacts and their ids, cns) gives the order id the other calls take;
  `register` / `transfer` (customer by email via `customers/details`, else `customers/v2/signup`, plus a `contacts/add`
  of type Contact; NoInvoice), `renew` (with `exp-date` = endtime, so a repeat can't renew twice), `modify-ns`,
  `modify-contact`, `add-cns` / `modify-cns-ip` / `delete-cns-ip`, `enable-` / `disable-theft-protection`. TLDs that need
  their own contact type (.eu, .uk, .ca, …) are not handled yet.
  These five were written from memory of each API (docs unreachable from the cloud; the WHMCS modules he uploaded are
  ionCube-encoded except Namecheap's API client, which confirmed its calls) and are untested against real accounts.
- **SSL certificates** (type `ssl`): providers are plugins implementing `App\Certificates\CertificateModule`
  (`PluginManager::certificateModules()`, keyed by `certificateKey()`); only `App\Actions\CertificateLifecycle` calls
  them. A service's `package` is `<key>:<product code>` (`CertificateLifecycle::package()`, products cached an hour as
  plain arrays), its 1:1 `certificates` row (`Service::certificate()`) keeps the remote order id, status
  (`CertificateStatus`), validation method and details, CSR, encrypted private key (made by `App\Certificates\Csr`,
  RSA 2048, unless the CSR is the client's own), certificate, CA bundle, `expires_at` (this certificate) and
  `ends_at` (the order). `SetUpService` orders it (`order()`, safe to re-run); the order length is the longest product
  period within the billing cycle. Since March 2026 a certificate lasts at most 200 days, so a yearly order gets a
  reissue inside it; `gaiacp:check-certificates` (hourly) refreshes pending ones, reissues 30 days before
  `expires_at` when `ends_at` is later, renews (a new order, old id in `previous_orders`) 30 days before `ends_at`
  when `next_due_date` is beyond it. A wildcard is never validated by file. Emails `ssl_validation` / `ssl_issued`.
  On the client's own hosting (`App\Certificates\CertificateHosting`, Settings → Domains → `domains.ssl_own_hosting`,
  on by default): when the certificate's domain (or it without `www.`) is an active hosting service of the same client
  on a server whose provisioner implements `App\Provisioning\InstallsCertificates`, a new order picks a method that
  server can do (unless one is given), and after an order, reissue, renewal or method change the provisioner puts the
  validation in place (`details()`: only a file under `/.well-known/pki-validation/` on the domain, or a record in its
  zone), logs `ssl.validation_placed`, asks the provider to look again and skips the validation email. Once issued, it
  is installed there (`ssl.installed`; `certificates.hosting_service_id`, `validation_placed_at`, `installed_at`);
  a failure logs `provisioning.failed`, keeps the error on the certificate and leaves it to the client (validation)
  or SSL → Install on hosting. Only with GaiaCP's own private key. cPanel: `certificateValidationMethods()` http /
  https, the file under UAPI `DomainInfo::single_domain_data`'s `documentroot` (folders by API 2 `Fileman::mkdir`
  through WHM `cpanel`, errors ignored, then UAPI `Fileman::save_file_content`), install by UAPI `SSL::install_ssl`
  (`domain`, `cert`, `key`, `cabundle`), all through WHM `uapi_cpanel`. Plesk: dns only (the XML API has no file
  calls), `dns get_rec` / `add_rec` (`site-id` of the subscription, host relative to the zone), install by
  `certificate install` into the subscription (`webspace`, name `GaiaCP <domain> <8 of its sha256>`, "already exists"
  is fine) then `webspace set` vrt_hst `ssl` + `certificate_name`. Untested on real servers. `key` / `pvt` /
  `private_key` are masked in the module log.
- **GoGetSSL** (`plugins/GoGetSsl`, key `gogetssl`, off by default; settings `gogetssl.username` / encrypted
  `password` / `dcv_method`): `POST /auth/` (`user`, `pass`) gives an `auth_key` sent as a query parameter on
  every call to `https://my.gogetssl.com/api` (no test system: the old sandbox host is gone); errors are `{error, message,
  description}`. Calls: `/products/ssl/`, `/orders/add_ssl_order/` and `/orders/add_ssl_renew_order/` (csr,
  `dcv_method`, `webserver_type=-1`, admin_ / tech_ contacts, org_ fields for OV), `/orders/status/{id}` (`crt_code`,
  `ca_code`, `valid_till`, `end_date`, `approver_method` dns / http / https / email, `reissue_now`),
  `/orders/ssl/reissue/{id}`, `/orders/ssl/change_dcv/{id}`, `/orders/ssl/revalidate/{id}`,
  `/orders/ssl/resend_validation_email/{id}`, `/orders/cancel_ssl_order/`, `/account/balance/`. Built from GoGetSSL's
  PHP SDK, since its docs were unreachable; not tried against the real API yet.
- Registrars that email the EPP code instead of returning it (Enom) implement `App\Provisioning\EmailsEppCode`:
  their `eppCode()` returns '', `DomainLifecycle::eppCode()` returns null and logs that it was emailed, and
  `emailsEppCode()` lets the admin and client actions say so before and after. Phone numbers go out as
  `App\Support\EppPhone::format()` ("+30.2101234567").
- Optional registrar capabilities, offered by the admin's Registrar menu and the client's domain page
  (`App\Filament\Actions\DomainRegistrarActions`, client switches `client_area.domain_contacts` /
  `domain_child_nameservers` / `domain_lock`) only when `DomainLifecycle::supports()` finds them:
  `ManagesDomainContacts` (`contactRoles()` without a call, `contacts()` → `App\Provisioning\DomainContact` by role,
  `saveContacts()`; easy.gr actions 6 / 7 with registrant, admin, tech; Enom `GetContacts` / `Contacts` one
  ContactType at a time, with AuxBilling as billing), `ManagesChildNameservers` (private nameservers under the domain;
  easy.gr action 8 registers or changes, 10 deletes; Enom `RegisterNameServer` / `UpdateNameServer` /
  `DeleteNameServer`; registrars can't list them, so the ones made here are kept in `domains.child_nameservers`)
  and `ManagesRegistrarLock` (Enom `GetRegLock` / `SetRegLock`; easy.gr has none). `ChecksAvailability` answers the
  client area's domain search (`App\Support\DomainSearch`; Enom `Check`, RRPCode 210 free / 211 taken; easy.gr action 0 as a GET, as its
  whoisservers.php for WHMCS asks: a reply with "not exist" is free, an error or `done` 0 falls back to RDAP / DNS). Enom's commands come from memory
  of its API and are untested
- Servers also keep optional `max_accounts`, `monthly_cost_cents` (base currency), `ip_address`, `status_url`.
  `Server::accounts()` = active / suspended hosting (`withAccountsCount()`, `accountsText()` "33/120 (28%)",
  `optionLabel()` in the order / service pickers); the accounts bar (list and dashboard) is `filament/servers/accounts-bar`, a thin line that turns orange from 70% and red from `ServerCapacity::NEARLY_FULL`; the uptime bar uses the shared meter `filament/servers/meter`.
  "Log in to control panel" = `Admin\ServerPanelLoginController` (`filament.admin.server-panel-login`, super admins) →
  `App\Actions\ServerPanelLogin` (logs `server.panel_login`) → `HostingProvisioner::adminLoginUrl()`.
  `IncomeForecast::serverCosts()` (active servers) gives Income forecast's and Server revenue's profit columns
