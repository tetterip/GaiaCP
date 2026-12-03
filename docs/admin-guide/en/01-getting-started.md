# Getting started

This guide is for the people who run a hosting business with GaiaCP: the admins who sell, bill, set up and support.
It explains what each part of the admin panel is for and the order to set things up in. Developers have their own
guides: [writing a plugin](../../plugin-tutorial.md) and [using the API](../../using-the-api.md).

GaiaCP has two sides. The **admin panel** at `/admin` is where you work. The **client area** at the site root is where
your clients log in to order, pay and look after their services. Everything a client does there you can see and undo
here.

## Install

GaiaCP needs PHP 8.3 or newer and a MySQL or MariaDB database (SQLite is enough for a small install: the installer
offers both).

1. Create an empty database and a user for it.
2. Upload and unzip the release zip (GitHub → Releases → `gaiacp-<version>.zip`) at the site's root or in a subfolder
   such as `example.com/billing/`. Point the document root at its `public/` folder if your hosting lets you; on Apache
   and LiteSpeed it also works as it is, thanks to the `.htaccess` it ships with. On nginx, see [Document root](../../installation.md#document-root).
3. Open the site. Every page goes to the installer, which checks PHP, asks for the database, your business name, the
   region and the first admin. Its first page asks for a setup code: open `storage/app/private/install-code.txt` on
   the server (File Manager or FTP) and copy it, so nobody else can install your copy before you. Run it right after
   uploading.
4. Add the cron line the installer shows you. Without it nothing automatic happens: no payment notices, no reminders,
   no suspensions. It runs every minute:

   ```
   * * * * * cd /path/to/gaiacp && php artisan schedule:run >> /dev/null 2>&1
   ```

From SSH, `php artisan gaiacp:install` asks the same questions in the terminal. To run it in Docker instead, see
[Docker](../../docker.md).

## The setup guide

Log in at `/admin` with the admin you created. The dashboard opens with **Finish setting up GaiaCP**, the setup
guide. It takes you through the rest in order: your business, region and languages, mail, payment methods, tax, a
server, domain prices, your first product, the client area and terms, the public area
(what visitors see before they log in), backups, cron and two-factor sign-in. Each step
opens the page where you do it and ticks itself once it is done. Skip the steps you don't need; **Hide** takes the card
off the dashboard. It stays under Settings → General → Setup guide.

Before that, on the first login, a short **tour** lights up the menus one by one: clients and orders, services, payment notices,
support, the search and the bell, and this guide. Each admin gets it once, with only the parts their access level
opens; the menu under your name → **Tour** shows it again. Admins who were there before the tour came don't get it by
themselves.

The chapters of this guide follow roughly the same order, so you can read them alongside it.

## Finding your way around

The **sidebar** has five groups:

- **Main**: the Dashboard, Clients, Orders, Quotes, Leads and Messages to clients.
- **Billing**: Payment notices, Payments, Coupons and Reports (and Invoices and Affiliates, once they are on).
- **Services**: Hosting, Domains and Other services, Site checks, the Upgrade and Cancellation requests clients send,
  and the Module queue.
- **Support**: Tickets, the Knowledge base, Announcements, Downloads and Pages.
- **System**: the Activity log, Settings and this Help.

On a computer the arrow by the logo folds the sidebar to its icons, for more room on the page: point at an icon to
see its name, and a dot on it means it has something waiting (the number shows again when you unfold it). The browser
remembers your choice. On a phone the menu is a drawer as before.

**Settings** (in the sidebar and in your user menu) is a page of cards in groups: General, Billing, Products & domains,
Client area, Support, Email & notifications, Integrations, AI assistant, Security, System and Logs. Its search box finds a setting by
name, in your language or in English ("plugin" finds Plugins whatever language the panel is in). Each settings page has its own Save; the bar at the bottom tells you when something is not saved yet.

The **top bar** has the search (press `/` or Ctrl/⌘ + K: clients, services and domains, leads, quotes and tickets), a link
that opens the client area in a new tab, **New order**, and the **bell**. Swipe a notification
left or right to remove it, with a finger or by dragging it with the mouse or trackpad.

Press `?` anywhere to see the keyboard shortcuts: `g` then a letter goes to a page (`g c` Clients, `g d` Dashboard),
`n` then a letter starts a new record. If you use speech input, or the single keys get in your way, turn them off in
**Profile** → **Keyboard shortcuts**; the user menu → **Keyboard shortcuts** still shows the list.

A date can be picked from the calendar or typed in its field, in the format of Settings → General → Region
(`09/04/2028`, `9.4.28` or just `090428`). It is kept on Enter or when you leave the field; a date that does not exist
puts the old one back.

The version number at the foot of every page (or the user menu → **About GaiaCP**) opens a short About: the version,
what it runs on (PHP, Laravel, Filament), the licence and links to this guide, Updates and GitHub. Handy when you report a
problem.

## Mass actions

Most lists have checkboxes: tick rows (up to 100), or the box in the header for the whole page, and open the menu
that appears above the list. Before anything runs, the window says how many of the picked rows it applies to and why
the rest are left out, and one message afterwards sums up what was done and names any that failed. Each action does
what the same button on a single record does (the same checks, server or registrar calls, emails and activity log),
row by row, so one failure never stops the others.

- **Payment notices**, **Orders**, **Clients**, **Leads**, **Quotes**, **Coupons**: see their chapters.
- **Services** (Hosting, Domains, Other services): Change price, Suspend (one reason for all), Unsuspend, Send
  message to their clients, End at the end of the cycle or Keep renewing (for a domain, Auto renew off or on), and
  Sync domains.
- **Tickets**: Close, Assign to, Change priority, Move to department.
- **Module queue**: Retry (never a termination, which asks for your password one at a time) and Mark resolved.
- **Cancellation requests**: Approve or Decline. **Upgrade requests**: Decline (each approval asks for its own price).
- **Products**: Hide, Unhide, Retire, Bring back. **Announcements**: Publish now, Unpublish, Delete.
  **Knowledge base**: Publish, Unpublish, Delete.
- **Banned IP addresses**: Lift ban. **Plugins**: Enable, Disable. **Webhook deliveries**: Resend.

**Send message** (on services, orders and clients) is shown only to admins who can open Clients, since it makes a
message under Clients → Messages to clients.

## Your profile

Your user menu → Profile is yours alone:

- **Language** of the panel, and **Theme** (Gaia, Flat or Glass; the default is set in Settings → General).
- **Two-factor authentication**: after your password you also type a code from an app on your phone. Turn it on: a
  stolen password alone then can't open the panel.
- **Notifications**: whether the bell shows you what happened (new orders, payments, tickets, servers going down…).
  It never tells you about what you did yourself, and only about the areas you can open.
- **Push notifications**: the same notifications on your phone or computer even while GaiaCP is closed. Add GaiaCP to
  your phone's home screen first (it works as an app), then turn push on for that device.

## The dashboard

Across the top are the day's numbers: the income recorded today, new orders, new clients and the tickets waiting for
us, each next to yesterday's and opening its list (you see the ones for the areas you can open).

Under them the dashboard shows what needs you today: the open balance (what clients owe, which notices are past due
or fall due in 7 days, and what the renewals of the next 30 days should bring, which opens the Income forecast report),
orders and income over time, the renewals coming up, your servers with their accounts and uptime, the support tickets
waiting for an answer and **Needs attention**, the day's to-do list: cron stopped, servers down, pending orders,
cancellation and upgrade requests, client change requests, tickets waiting for a reply over 24 hours, leads to contact
today, overdue notices and those due today, domains to check at the registrar (auto renew on and the registrar's expiry
within 14 days, or well before the date they are paid up to), sent quotes ending within 3 days, and what failed in
the last 3 days (panel or registrar calls, backups, emails, updates), one line per kind with how many there were.
Each line opens what it is about (a list holds just those, with a chip such as **To check at the registrar** on) and goes away once that is dealt with; when nothing waits, the card is not shown at
all. The urgent lines (red) come first. It shows its first six lines; **Show … more** unfolds the rest. The card
starts across the top, over both columns, with its lines in two columns on a wide screen.

Three of its lines have a button for the one thing that needs no choice: **Complete it** on the pending orders
(each item on the registrar and server it would get by itself, as the bulk action of the Orders list does; open the
order instead when you want to pick them), **Retry** on the module queue (every open item except terminations, which
ask for your password in the queue) and **Reply** on the waiting tickets, which opens the one that waited longest.
The rest of the line still opens its list.

**Recent activity** shows the last eight payments, orders, new clients, cancellations and ticket replies from the
Activity log, newest first; the buttons over it show one kind only. You see it when you can open the Activity log.
It and the Activity log show the usual entries in your language, with dates in your region's format; the log
keeps them in English, so a rarer entry may still read in English.

On the **Servers** card each server has its status dot and, with monitoring, its uptime over 30 days beside its name;
a server whose accounts reach 85% of its maximum is marked **Nearly full**, and **Full** at the maximum.

**Renewals** lists the seven most urgent services that are overdue or due in the next 30 days, in groups (past due, in
7 days, later), with what each costs and its due date. A row opens the service, the button at its end records its
payment, and **All services** opens the whole list.

The cards sit in a row across the top and, under it, two columns of the same width, each filling down on its own so
a short card leaves no gap under it; on a phone the top row comes first, then the first column, then the second. To
move a card, drag it by the handle at the middle of its top edge (it shows when you point at the card) to another
place in its column, into the other one or into the row across the top (a dashed box shows there while you drag, when
it is empty), or focus the handle and press the arrow keys (left and right change column, up from the top of a column
goes to the top row); the new layout is saved at once. **Show / hide cards** picks which cards show, and **Back to the default** there puts the order and
the hidden cards back. The layout is yours; other admins keep theirs. Admins with fewer rights see only the cards for
the areas they can open.

## What GaiaCP does not do

Two things on purpose, so you know where they happen instead:

- **It does not send invoices to a tax authority.** Its "payment notices" are proformas: they say what is owed and by
  when. Invoices are your choice: issue them in your accounting software, or turn on Settings → Billing → **Invoices**
  so that each paid notice also gets a numbered invoice, with credit notes to undo one (see
  [Billing](06-billing.md)). Sending them to your tax authority (myDATA, Peppol…) is not built in.
- **It never charges a card by itself.** You record payments, or a payment plugin (Stripe Checkout, PayPal) records what
  the client paid on the provider's own page. There are no saved cards and no automatic charges.

Next: [Your business and email](02-business-and-email.md).
