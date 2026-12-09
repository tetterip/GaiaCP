# Changelog

Every version of this plugin, newest first. The version is in `plugin.json`; it ships with GaiaCP.

## [1.13.0] - 2026-12-09

- **Every domain on the server** (`ListsDomains`): WHM `get_domain_info` lists each account's main, addon and parked
  domains, so Sales opportunities counts them as hosted; a login that may not call it reads each account's UAPI
  `DomainInfo::list_domains`. Not yet tried on a real server

## [1.12.0] - 2026-12-03

- **Reseller accounts:** a hosting product or service marked Reseller account is created as a WHM reseller
  (createacct with `reseller`, then setupreseller and the chosen privilege list with setacls `acllist`; the product's
  Reseller privileges come from WHM's ACL lists). Suspend, unsuspend and terminate use suspendreseller,
  unsuspendreseller and terminatereseller, which act on every account the reseller owns; Log in opens WHM; Change package
  sets the privilege list again. Needs a root login. Not yet tried on a real server

## [1.11.1] - 2026-12-01

- Security: WordPress (WP Toolkit) goes through the account's own cPanel first, which sees only its sites; WHM, which
  sees every site on the server, is used only when the account's cPanel refuses (remembered a day)
- Security: the one-time URL of `create_user_session` (Log in to cPanel / WHM, shortcuts) is masked in the module log

## [1.11.0] - 2026-11-28

- Client area links inside the client's cPanel (`LinksClientArea`): a group named after the company with payment notices,
  support tickets, profile, upgrade and a new domain, through WHM's `create_integration_group` / `create_integration_link`
  (removed again with `remove_integration_link`); a reseller login needs the "cpanel-integration" privilege. Not yet
  tried on a real server

## [1.10.3] - 2026-11-28

- Fixed: Log in to WordPress was refused with HTTP 415; WP Toolkit wants a JSON body on every POST, even an empty one, so one is always sent (`{}` when there is nothing to send)

## [1.10.2] - 2026-11-28

- Fixed: Database space in the usage read cPanel's byte counts as megabytes (698 MB showed as 698.4 TB); StatsBar's `_count` / `_max` are bytes

## [1.10.1] - 2026-11-28

- WordPress with a reseller's token: WHM gives WP Toolkit's API only to a user with the wp-toolkit privilege (root has it, a reseller usually not), so after WHM refuses (remembered for a day) the list, login and install go through the account's own cPanel session (`/3rdparty/wpt/`), which sees only that account's sites

## [1.10.0] - 2026-11-28

- More Quick shortcuts in the client area: Email forwarders (`Email_Forwarders`), Autoresponders (`Email_AutoResponders`), Domains (`Domains_domains`) and Cron jobs (`Cron_Home`), as WHMCS's cPanel module opens them; not yet tried on a real server

## [1.9.0] - 2026-11-28

- WordPress in the client area (`ManagesWordPress`): lists the account's WP Toolkit sites, opens one's dashboard signed in and installs a new one, through WP Toolkit's REST API in WHM (`/cgi/wpt/`, with a WHM session); not yet tried on a real server

## [1.8.1] - 2026-11-26

- The CPU bar reads the load average of the last 5 minutes (`five` of systemloadavg) instead of the last minute, so a short burst at the moment of reading no longer shows as a busy hour.

## [1.8.0] - 2026-11-26

- Package sizes: the package pickers show each package's disk space and bandwidth from WHM's `listpkgs` (`QUOTA`, `BWLIMIT`; `DescribesPackages`)

## [1.7.0] - 2026-11-24

- CPU on the dashboard: the server's load average from WHM (`systemloadavg`, `ReportsLoad`), read every 5 minutes; the processor cores come from the server form (not yet tried on a real server)

## [1.6.0] - 2026-10-27

- SSL certificates on the client's own hosting: the validation file goes into the website's `/.well-known/pki-validation/` (UAPI `Fileman::save_file_content`) and the issued certificate is installed with UAPI `SSL::install_ssl` (`InstallsCertificates`; not yet tried on a real server)

## [1.5.1] - 2026-10-26

- Translated into German, Spanish, French, Italian, Dutch, Polish, Brazilian Portuguese and Turkish (machine translated)

## [1.5.0] - 2026-10-23

- Lists every hosting account on the server (`ListsAccounts`), for Servers → Compare with the server

## [1.4.0] - 2026-10-19

- Quick shortcuts in the client area: Email accounts, File Manager, MySQL databases, phpMyAdmin, Statistics and Backups, each opened already signed in (not yet tried on a real server)

## [1.3.0] - 2026-10-17

- Servers → Log in to control panel: a one-time WHM session for the server's own user (`create_user_session` for `whostmgrd`)

## [1.2.0] - 2026-10-11

- Usage: disk space and this month's bandwidth against the account's limits, from WHM `accountsummary` (disk) and `showbw` (this month's bandwidth), plus email accounts, databases and their space, addon / parked domains and subdomains from the account's StatsBar (UAPI through `uapi_cpanel`)

## [1.1.0] - 2026-10-11

- Client area login: a one-time cPanel session for the account (WHM `create_user_session`), behind "Log in to cPanel"

## [1.0.0] - 2026-10-10

- Hosting accounts on cPanel / WHM over WHM API 1 with an API token: create, suspend, unsuspend, terminate, change package and password, account state
