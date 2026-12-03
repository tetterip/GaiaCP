# Changelog

Every version of this plugin, newest first. The version is in `plugin.json`; it ships with GaiaCP.

## [1.4.0] - 2026-12-03

- **Reseller accounts:** a hosting product or service marked Reseller account is created as a DirectAdmin reseller
  (CMD_API_ACCOUNT_RESELLER, on a reseller package, the server's shared IP); only the admin login may make one. Change
  package uses CMD_API_MODIFY_RESELLER; suspend, unsuspend and delete act on its users too. Compare with the server
  lists the admin's resellers too. Not yet tried on a real server

## [1.3.1] - 2026-11-26

- The CPU bar reads the load average of the last 5 minutes (`five`) instead of the last minute, so a short burst at the moment of reading no longer shows as a busy hour.

## [1.3.0] - 2026-11-24

- CPU on the dashboard: the load average from `CMD_API_LOAD_AVERAGE` (`ReportsLoad`), read every 5 minutes; the processor cores come from the server form (not yet tried on a real server)

## [1.2.0] - 2026-11-12

- Log in opens DirectAdmin already signed in: a one-time link from its JSON API (`POST /api/login`), else the login page as before
- Suspend and unsuspend send `dosuspend` / `dounsuspend` (as Blesta's DirectAdmin module), since the older `suspend` field is read as a toggle

## [1.1.1] - 2026-10-26

- Translated into German, Spanish, French, Italian, Dutch, Polish, Brazilian Portuguese and Turkish (machine translated)

## [1.1.0] - 2026-10-23

- Lists every hosting account on the server (`ListsAccounts`), for Servers → Compare with the server

## [1.0.0] - 2026-10-19

- Hosting accounts on DirectAdmin over its legacy API (`CMD_API_*`, port 2222), as the admin or a reseller with a login key or password: create (`ACCOUNT_USER`), suspend, unsuspend and delete (`SELECT_USERS`), change package (`MODIFY_USER`) and password (`USER_PASSWD`), account state, packages (`PACKAGES_USER`)
- New accounts go on the server's "IP for new accounts", else the login's first IP (`SHOW_RESELLER_IPS`); generated usernames stay within DirectAdmin's 10 characters
- Usage: disk space and bandwidth against the package's limits, plus mail accounts, databases, domains, parked domains and subdomains (`SHOW_USER_USAGE` / `SHOW_USER_CONFIG`)
- Client area and Servers login open the DirectAdmin login page
