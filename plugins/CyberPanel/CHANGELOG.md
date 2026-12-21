# Changelog

Every version of this plugin, newest first. The version is in `plugin.json`; it ships with GaiaCP.

## [1.1.1] - 2026-12-21

- A new website is no longer created under a CyberPanel user that was there before: GaiaCP asks first (`getUserInfo`)
  and says to change the username
- The password of the login GaiaCP itself uses (`admin`) is never changed from a service

## [1.1.0] - 2026-11-24

- CPU on the dashboard: the load average and processor cores from the cloud API's `systemStatus` (`ReportsLoad`), read every 5 minutes (not yet tried on a real server)

## [1.0.2] - 2026-11-04

- Tested on a real CyberPanel 3.0: a clear message when the API key from Users → API Access is put in the password
  field (CyberPanel takes only the admin password for creating, suspending and deleting websites)

## [1.0.1] - 2026-10-26

- Translated into German, Spanish, French, Italian, Dutch, Polish, Brazilian Portuguese and Turkish (machine translated)

## [1.0.0] - 2026-10-25

- Hosting accounts on CyberPanel as its `admin` user (port 8090): create (`/api/createWebsite`, the owner user with
  it), suspend and unsuspend (`/api/submitWebsiteStatus`), delete (`/api/deleteWebsite`, then the owner user once it
  has no websites left), change package (`/api/changePackageAPI`) and password (`/api/changeUserPassAPI`), packages
  (`/api/listPackage`), account state and every website on the server (cloud API `fetchWebsites`), usage (cloud API
  `fetchWebsiteData`)
- New websites start on the PHP version picked under Settings → CyberPanel (PHP 8.2 unless changed)
- Client area and Servers login open the CyberPanel login page
