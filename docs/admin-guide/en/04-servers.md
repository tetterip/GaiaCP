# Servers

Hosting accounts are created on your servers through their panel's API. GaiaCP works with **cPanel / WHM**, **Plesk**,
**HestiaCP**, **DirectAdmin**, **CyberPanel**, **Virtualmin** and **Enhance**, and with **Proxmox VE** for VPS. Each panel is a plugin
under Settings → System → Plugins: the first four are on from the start, CyberPanel, Virtualmin and Proxmox VE are off
until you switch them on, Enhance comes from the plugin catalogue, and you can switch off the ones you don't use. Servers are under Settings → Products & domains → **Servers** (super admins only).

## Adding a server

Fill in the name, type, hostname and port, then the API login. Credentials are stored encrypted and never shown again:
leave the field blank to keep the current one. Press **Test connection**: it shows the panel's version and the packages
it found.

| Panel | Port | Login |
|---|---|---|
| cPanel / WHM | 2087 | `root` or a reseller, with an API token (WHM → Development → Manage API Tokens) |
| Plesk | 8443 | the admin login and password, or an empty login and a secret key (`plesk bin secret_key -c -ip-address <GaiaCP's IP>`) |
| HestiaCP | 8083 | an empty login and an access key as `ACCESS_KEY:SECRET_KEY` (allow the API and GaiaCP's IP first) |
| DirectAdmin | 2222 | the admin or a reseller, with a login key that may use the API |
| CyberPanel | 8090 | `admin` and its password, with API access on (Users → API Access) and two-factor authentication off |
| Virtualmin | 10000 | `root` (the master administrator) and its password |
| Enhance | 443 | your organisation's ID as the username, with an access token (Settings → Access tokens) |
| Proxmox VE | 8006 | the API token ID (`root@pam!gaiacp`) and its secret (Datacenter → Permissions → API Tokens, Privilege Separation unticked) |

Most panels only answer the IP addresses you allow: allow your GaiaCP server's address. **Verify TLS certificate** is
for a server still on a self-signed certificate; turn it back on once it has a real one.

## Giving GaiaCP the least access

Whoever controls GaiaCP can do on a server whatever its login allows, so give each server the smallest login that does
the job. Adding a server or changing its login emails the super admins, and replacing a stored token asks for your
password.

- **cPanel / WHM**: a reseller's token reaches only that reseller's accounts; `root`'s reaches the whole server. In WHM →
  Manage API Tokens you can also limit a token to some privileges. GaiaCP calls `version`, `listpkgs`, `listaccts`,
  `createacct`, `suspendacct`, `unsuspendacct`, `removeacct`, `passwd` and `changepackage` for accounts; `accountsummary`,
  `showbw` and `uapi_cpanel` / `cpanel` for usage, disk and the client area's shortcuts; and `create_user_session` for
  **Log in** (yours and the client's). Leave out what you don't use, then press **Test connection** and try each action
  once on a test account.
- **DirectAdmin**: a reseller's login key reaches only that reseller's users. A login key can also be limited to the
  commands it may run and to GaiaCP's IP address.
- **HestiaCP**: newer versions let an access key be limited to some API commands; GaiaCP runs `v-list-sys-info`,
  `v-list-users`, `v-list-user`, `v-list-user-packages`, `v-list-web-domains`, `v-add-user`, `v-add-domain`,
  `v-suspend-user`, `v-unsuspend-user`, `v-change-user-password`, `v-change-user-package` and `v-delete-user`.
- **Enhance**: an access token takes a role; pick the smallest that may manage customers and subscriptions.
- **Proxmox VE**: the token needs to create VMs, users and permissions, which is close to full access to the node.
- **Plesk**, **CyberPanel** and **Virtualmin**: their APIs need the administrator, so there is nothing smaller to give. Limiting the API
  to GaiaCP's IP address matters most here (in Plesk, the secret key above is already tied to one address).

See [Keeping GaiaCP safe](12-admins-and-security.md#keeping-gaiacp-safe) for the rest.

The optional **Capacity and costs** fields help you run the servers:

- **Maximum accounts**: the Servers list shows accounts against it ("33/120") and new orders skip a full server.
- **Processor cores**: for the CPU share on the dashboard (see [CPU on the dashboard](#cpu-on-the-dashboard)) when
  the panel gives only the load average. Plesk, CyberPanel and Proxmox fill it in by themselves.
- **Monthly cost**: Reports → Income forecast and Server revenue show the profit after it.
- **IP address**: used for new accounts where the panel needs one, by Site checks and by the IP blacklist check.
- **Status page URL**: opened from the Servers list.

**Log in** on the Servers list opens the panel already signed in (on HestiaCP, CyberPanel, Virtualmin and Enhance, its login page; on
DirectAdmin too when the server signs in with a login key instead of a password). A client's **Log in** on a DirectAdmin account opens it already
signed in, and falls back to the login page on an older DirectAdmin.

On Plesk each client is one Plesk customer, and each hosting service a subscription to the service plan. The client's
Plesk login is the username and password of their first service there; **Change password** on that service changes the
login too, while on their other services it changes only the subscription's FTP / SSH user. There (and when the customer
was made by hand in Plesk) the Change password window names the client's real Plesk login and offers **Also change the
Plesk login**; the client gets the same tick in the client area. That login is the same for all the client's subscriptions.
A subscription moved to another client stays under the old client's Plesk customer: its new client gets no **Log in** to
Plesk and no tick, until you move the subscription to their own customer in Plesk.

A new subscription gets the server's **IP for new subscriptions** (or its first shared IPv4) and, when Plesk has a
shared IPv6 address, that one too, so the site answers on both. Put an IPv6 address in that field to give new
subscriptions only that one.

The client area's **WordPress** part (Settings → Client area → Hosting → WordPress) uses WP Toolkit's REST API: on Plesk at
`/api/modules/wp-toolkit/v1/` with the server's login (switch the API on under Tools & Settings → Remote API (REST) if
Plesk asks), on cPanel inside the account's own cPanel (`/3rdparty/wpt/`), through a cPanel session that WHM's
`create_user_session` opens for the account, so it sees only that account's sites. When the account's cPanel refuses (WP
Toolkit not in its package's feature list), GaiaCP asks WHM instead (`/cgi/wpt/`), which needs the **wp-toolkit**
privilege: root has it, a reseller only if the server's owner gives it (WHM → Edit Reseller Nameservers and Privileges).
It lists only the sites of the account's own domains: on Plesk the subscription's domain and the domains and subdomains
Plesk lists under it, on cPanel the account's main domain and its subdomains, leaving out a subdomain that is another
hosting service's domain on the same server. A server without WP Toolkit shows the client
"can't be shown right now".

**Client area links inside cPanel** (Settings → Client area → Hosting → Client area links in the control panel, on by
default): each new cPanel account gets a group of links named after your company (Settings → General → Company) with
Payment notices, Support tickets, My profile, Upgrade / downgrade and Register a domain, in the client's language. Each
opens the client area, which asks for the client's login first when they are not signed in there; Upgrade / downgrade
opens that window on the service's page. A link shows only while the client area offers it (tickets on, a package to
move to, domains for sale). For accounts made before, or after changing the company name or turning tickets on, use
Account → **Add client area links** on the service, or pick several in Services and use the same bulk action: links added
before are replaced and the ones no longer offered are removed. WHM adds them with `create_integration_link`: a **root**
token can always do it; a **reseller** token only when root gave the reseller the "Manage cPanel Integration Links"
privilege (WHM → Edit Reseller Nameservers and Privileges). Without it the account is created as usual and the failure
is in the activity log as "account.client_links failed".

On CyberPanel a hosting account is a **website** (the service's domain) owned by a CyberPanel user with the service's
username; the password is that user's CyberPanel login. The username is always a new CyberPanel user: when one with that
name is already there, the set up stops and asks for another username, and the password of `admin` is never changed from a service. Packages read like `Default` (the built-in one) or `admin_Pro` (one an admin added). New websites start on the
PHP version picked under Settings → Integrations → **CyberPanel** (PHP 8.2 unless you change it).

On Virtualmin (off until you switch it on under Settings → System → Plugins) a hosting account is a top-level **virtual server**
for the service's domain, owned by a user with the service's username, on a Virtualmin **plan** (the product's package)
with the plan's features. The password is that user's Virtualmin / Usermin login, FTP and SSH password. Suspend
disables the virtual server; terminate deletes it with its files, mail and databases.

### Enhance

Install the **Enhance** plugin from the plugin catalogue (Settings → System → Plugin catalogue), then switch it on under Settings → System → Plugins. The hostname is the control panel's
address (e.g. `cp.example.com`). A hosting product's package is the name of an Enhance plan. Each client becomes an
Enhance customer with a login under their email, and each hosting service a subscription to the plan with a website for
its domain. The client has one Enhance login for all their services on that server: its password is the first
service's, and **Change password** changes it for all of them. The client area's **Log in** opens Enhance already
signed in. Customers and websites you made in Enhance yourself are found by the client's email and the domain; a website
that was there before the order is used only when you say so (see The Account menu).
It was built without a real Enhance server: try Test connection and one order first, and tell us what it says.

## Which server a new account goes to

A hosting product lists the **servers** that have its package. A new order, a new service and a client's order go to
the least full active one; full servers are skipped, and inactive ones are never offered. New order and Complete order
still let you pick another. When every server is full, setup stops and asks you for one.

## The Account menu

A hosting service's page has an **Account** menu:

- **Log in to cPanel / Plesk / …**: opens the client's own account on the panel in a new tab, signed in, as the client
  area's button does (active accounts only).
- **Create on server**: creates the account with the service's domain and package. The username (from the domain) and
  password are generated when left empty and kept encrypted on the service. It also works on an active account, to
  recreate it on another server after a move (the old server is left alone). An account that was already on the server
  before the order is never taken for the client's, even with the same username and domain: the service stays pending
  and the Module queue says why. If it does belong to this client, open **Create on server** again and turn on **Use the
  account that is already there**: it is linked as it is, with its own password and without a welcome email.
- **Change package** (always sent to the server, even when the service already names that package), **Change password**.
- On HestiaCP: **Free SSL (Let's Encrypt)** asks for a certificate for the account's domain and its aliases (www), and
  for its mail (mail.…), and puts it on the website. The domain must already point at the server. Run it again to
  renew; HestiaCP also renews it by itself. If only the mail one fails, the website keeps its certificate and the
  message lists the names it covers.
- **Suspend** and **Unsuspend**: these check the panel first, so they work even if the status was edited by hand.
- **Terminate**: deletes the account and its files on the server. You type the username to confirm.
- On a Proxmox VPS: **Start**, **Shut down**, **Restart** and **Force stop** (cuts the power, for a VPS that no longer
  answers).

Every action first asks the panel for the account's current state, so repeating one or retrying after a timeout does
no harm. When a call fails, the service is left as it was, the error shows on screen, and it is in the Activity log
and the dashboard's Needs attention. Turn on Settings → Logs → Logging → **Module log** to see each request and answer
(passwords masked) when you need to find out why. **Download** on the module log saves the entries it shows as a
JSON file, to attach to a bug report.

The **On the server** section on the service asks the panel, when the page opens, whether the account is **Active**,
**Suspended** or **Not found** there, next to the status stored in GaiaCP (**Check again** asks once more). When the two
differ, a red box says what that means for the client and offers to fix either side: for example Unsuspend on the server,
or Mark as suspended in GaiaCP (which changes only GaiaCP and emails nobody). A missing account offers Create on server;
a server that does not answer shows **Unknown** with its error.

The **Usage** section on the service shows disk space and this month's bandwidth against the package's limits, read
from the panel.

## VPS on Proxmox VE

The **Proxmox VE** plugin is off until you switch it on under Settings → System → Plugins. A VPS is a hosting service on a
Proxmox server:

- **Package = a template.** In Proxmox, make a KVM template with cloud-init for each plan (for example
  `debian12-2cpu-4gb`) and use its name as the product's package; Test connection lists the templates it found. A new
  VPS is a full clone of it, with its CPU, memory and disk, on the template's node. Changing the package takes the new
  template's CPU and memory (applied at the next shutdown and start) and grows the disk to its size; a disk never
  shrinks.
- **Address.** Settings → Proxmox → **IP addresses** keeps each server's addresses: a new VPS takes the first free one
  and gives it back when it is terminated. A server with none there gets its address by DHCP.
- **Password.** cloud-init gives the service's password to the login user (root, or the one under Settings → Proxmox).
  Change password sets it for the next start, and at once when the VPS runs the QEMU guest agent.
- **The client** gets a Proxmox user named after the service's username, with its password, which sees only their VPS
  (role PVEVMUser by default). Log in on their service page opens the Proxmox web interface, where they find its
  console. Start, Shut down and Restart are on their service page too, unless you switch them off under Settings →
  Proxmox.
- **Suspend** shuts the VPS down and locks the client's Proxmox user; **Terminate** deletes the VPS with its disks, the
  user, and frees its address.
- **The VPS's page** shows its state, processors, memory, disk size and IP addresses, read from Proxmox (kept for a
  minute; Read again reads now). An address it took by DHCP shows only when the VPS runs the QEMU guest agent:
  install `qemu-guest-agent` in the template and tick its Guest Agent option, or give the server addresses.
- **Welcome email.** Switch on the **VPS Welcome Email** under Settings → Email templates: a VPS then gets it in place of
  the Hosting Account Welcome Email, with its address, the user and password to log in inside it, and the Proxmox
  login with the server's own port.

GaiaCP finds each VPS again by its tags in Proxmox (`gaiacp`, `gaiacp-user-<username>`): don't remove them.

## Compare with the server

**Compare with the server** (on the server's page) reads every account on the panel and lists what doesn't match
GaiaCP: accounts only on the server (left behind, or never billed), services the server doesn't have, and differences
in suspension, package or domain. Each row has a one-click fix, on the server or in GaiaCP only; deleting an account is
never offered. Mark accounts you host for free as **Not billed on purpose** with a note, and **Add to GaiaCP** turns an
unbilled account into a service. With Settings → Automation → Compare servers nightly on, the bell tells you about new
differences each morning.

## Monitoring

Link each server to its monitor in an uptime service to see whether it is up: **Uptime Kuma**, **UptimeRobot**,
**HetrixTools** (from the plugin catalogue) or **Better Stack** (each a plugin with its own settings page under Integrations, where you enter the
API key). On the server, pick the monitoring service and the monitor. Every 5 minutes GaiaCP reads the status:

- the Servers list shows Up / Down / Pending / Maintenance and an uptime bar for 24 hours or 30 days;
- the dashboard's Servers card shows the same;
- super admins get the bell when a server goes down and when it is back;
- clients with services on it see a notice at the top of the client area while it is down or in maintenance (Settings
  → Client area → Server problems, with your own message).

## CPU on the dashboard

Every 5 minutes GaiaCP also asks each active server's panel how busy its processors are, and the dashboard's Servers
card shows a **CPU, 24 hours** chart under each one: the latest share beside the caption, and a column per hour, as
tall as that hour's average and in its colour (green, amber from 70%, red from the CPU warning). Point at a column for
the hour's average and highest share.

- Proxmox and Virtualmin measure the share themselves. cPanel, Plesk, DirectAdmin, HestiaCP and CyberPanel give the
  **load average** of the last 5 minutes, which GaiaCP divides by the processor cores: a load of 2 on 4 cores is 50%.
  The load also counts processes waiting for the disk, so it reads higher than the CPU usage graph of the panel's own
  monitoring (often by a third or more on a busy hosting server). A load higher than the cores shows as 100%.
- cPanel, DirectAdmin and HestiaCP don't say how many cores the server has: type them in **Processor cores** on the
  server. Until then the card shows the load itself ("Load 1.20") and an empty chart; the readings already kept get
  their share once the cores are entered.
- When a server stays at or above Settings → Automation → **CPU warning** (90% by default) for 15 minutes, super
  admins get the bell, once until it calms down. Leave the setting empty to not be warned.
- These reads stay out of the module log unless they fail. A panel that doesn't answer shows "—".

Two more plugins watch your servers:

- **IP blacklist check** looks up each active server's IP in spam blacklists (Spamhaus, SpamCop, Barracuda, PSBL)
  every hour and rings the bell when one is listed or removed.
- **Site checks** checks every day that each active hosting account's domain still points to its server and that its
  HTTPS certificate is valid and not about to expire. Problems are listed under Services → **Site checks** and go to
  the bell once.

Next: [Domains and SSL](05-domains-and-ssl.md).
