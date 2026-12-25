# Products

A **product** is something you sell: a hosting package, a domain, a yearly maintenance plan. Products live under
Settings → Products & domains → **Products**. They only fill in a new service: once a service exists it keeps its own
copy of the price, cycle, server and package, so changing a product never changes what existing clients pay.

## Types

- **Hosting**: an account on one of your servers (cPanel / WHM, Plesk, HestiaCP, DirectAdmin and the other panels). Set up the servers
  first: [Servers](04-servers.md).
- **Domain**: a domain name at a registrar. Domains are priced per TLD under Domain pricing, not as products; see
  [Domains and SSL](05-domains-and-ssl.md).
- **SSL certificate**: a certificate bought through the GoGetSSL plugin.
- **Maintenance**: work you do for the client on a cycle, such as website care. Clients see these read-only and can't
  order them; only you set them up.
- **Other service**: anything else. Other services can also be billed **One time** (moving a website, a design job):
  billed once and shown as Completed once paid.

## A new product

- **Name**: the label clients see on their services and in reminders.
- **Default cycle**: the billing cycle picked first on a new service or order.
- **Servers** and **Package** (hosting): the servers that have this package, and its name on the panel (the
  service plan on Plesk). A new order goes to the least full active server; see [Servers](04-servers.md). The package
  list shows each package's disk space and bandwidth (cPanel, Plesk, HestiaCP). With several servers it lists the
  packages all of them have; on cPanel reseller logins without the reseller's prefix, so `pyrgi` is set up as
  `ttrpgr_pyrgi` on one server and `ttrpeu_pyrgi` on another.
- **Reseller account** (hosting, cPanel / WHM, Plesk and DirectAdmin): each service is a reseller on the panel, who
  makes hosting accounts of their own. The **Package** is then what the reseller is made from: the reseller's own
  cPanel package, a reseller plan on Plesk, a reseller package on DirectAdmin. On cPanel, **Reseller privileges** is
  the WHM privilege list (ACL) it gets, as saved under WHM → Edit Reseller Nameservers and Privileges. Suspending a
  reseller suspends all of its accounts, and terminating it deletes them. The server's login must be allowed to make
  resellers (root on WHM, the admin on DirectAdmin). On Plesk the reseller gets no website of its own, and its usage is
  not shown.
- **Pricing**: switch on each cycle you offer (monthly to triennially) with its price and an optional **setup fee**,
  charged once with the first payment.
- **Setup**: when a new service of this product is set up: as soon as the order is placed, when the first payment is
  recorded, when you complete the order (the default), or never by itself (you use the Account or Registrar menu).
- **Hidden**: not offered in New order, but still available on a single new service.
- **Retired**: offered nowhere any more; services that have it keep it. The Products list hides retired products
  until you change its **Retired** filter; it also filters by **Group** (Other = no group), **Type** and **Tags**.
- **Show in client area**: off, clients can never order it and its services are hidden from them.
- **Limits**: **Quantity available** is how many more can be ordered, for a few dedicated servers or a launch offer.
  Each order takes one and a cancelled order gives it back; at 0 clients see the product as **Out of stock** and can't
  order it. **Client limit** is how many services of it one client can have at once (cancelled and terminated ones
  don't count): 1 for a free trial. Both are Unlimited by default. They hold for the client area, the public cart and
  the API; your own New order and accepted quotes can always go over them (the quantity then stays at 0). The products
  list has a Quantity available column.

A product with services has no Delete: retire it instead.

## Product groups

Settings → **Product groups** sorts your products on the order pages: Shared hosting, VPS, Email and so on. Each group
has a name per language, an icon and its own link (`/order/<group>`), and can show a **compare table**: list the
features (Disk space, Websites, Free SSL…) and fill in each product's values on the product form. A hidden group is
reached only through its link, handy for an offer you send to a few people.

Switch on **Public page** on a group to give it a page of its own at your site's address plus its link (for example
`https://example.com/web-hosting`), for visitors and search engines. It shows a page title, your text (Markdown), the
group's products with their prices and Order buttons, the compare table and your **questions** with their answers, all
per language. Write a text of your own there (what the service is for, what it includes, who it suits): search engines
skip pages that only repeat a price list. The search result description is what Google shows under the title. Once on,
the home page and the side menu link to the page, and it is in `/sitemap.xml`. A group's link can't be one the client
area already uses (login, cart, status…).

A product can have its own page too, inside its group's address (`https://example.com/web-hosting/business`): open its
**Public page** section, switch it on and write its text per language (an empty link is made from the name). It shows the
name, prices and Order button, its column of the compare table ("What is included") and your text, and the group's page
links to it. A product page without a text stays out of search results and the sitemap, so it never counts as a copy
of the order card. With more than one language, **Other languages** on the product holds its name and description as
clients see them in each language; your services keep the name they were ordered with.

Tick **Popular** on a product (its Order page section) to give it a badge on its order card, in the compare table and
on the public home page.

Pick a **Color** for a product (the circles under Popular) to give it its own colour there: its name, icon, price,
check marks, Popular badge and buttons take it, and its card gets a line in it along the top. **None** (the dashed
circle) keeps the client area's colour. A different colour per package helps clients tell them apart; tags and the
Sale badge keep their own colours.

Upload an **Image** for a product (its Order page section) to show your own picture at the top of its order card, its
card on the public home page and its group's page, and on its own page; it takes the icon's place there. A wide picture
works best (about 600 × 300 pixels); PNG, JPEG, GIF or WebP up to 5 MB. Without one, the icon shows as before.

## Product tags

Settings → **Product tags** holds your own labels: New, SSD, Legacy plan. Each has a name per language, a colour and a
**Shown to clients** switch, and you pick them on the product form (its Order page section). A tag shown to clients is
a badge after Popular in the same places (the first three of a product); every tag, shown or not, filters the Products
and Services lists and Messages to clients (With products tagged), so a hidden one is handy for your own grouping.

## Sale prices

A product's **Sale** section lowers its price for a while: a **Sale from** and a **Sale until** day (leave the first
empty to start now, the second to keep it until you remove it) and a sale price for each cycle you want on sale. Orders
placed during those days pay the sale price for their first period; renewals are at the normal price. While the sale
runs, clients see the normal price struck through and a red **Sale** badge before Popular and the tags, on the order
cards, the compare table and the public home page, with the day it ends. The day after its last day the normal price
is back by itself; nothing needs to run. New order fills in the sale price too (you can still change it), and the
Products list shows the products on sale. A coupon skips an item on sale unless it has **Also on sale prices** on.

## Product options

Settings → **Product options** holds choices offered with a product, such as a server
location, extra IP addresses, more disk. Make a group of options, attach it to products, and give each option a type
(a list, buttons, yes / no, or a quantity) and each choice a price per cycle (or a monthly price that is multiplied by
the months) and a setup fee. A quantity goes up to its Maximum, and never past 1,000,000 (also with no Maximum).

New order and the service form offer them, the service's price includes them, and the payment notice names them.
Clients pick the ones not marked hidden on the Order page. Options are billing only: nothing changes on the server, so
set up what the client chose by hand.

## Add-ons

Tick **Add-on** on a product to sell it only on top of another service (for some products or any): daily backups, a
dedicated IP, priority support. An add-on is added from a service's page (**Add-ons** tab) and becomes a service of
its own on the parent's cycle and due date, so both go on one payment notice. On a running service it is first owed
on the parent's next due date. It is suspended, unsuspended, ended and moved with its parent.

Clients can add add-ons to an active service from its page (they pay for the days until the next due date first), or
tick them under the product when they order. Like options, add-ons are billing only.

## Upgrades and downgrades

On a service, **Price → Upgrade / downgrade** moves it to another product of the same type. The new package is set
on the server at once; the new price applies from the next due date, unless you tick **charge the difference now**,
which bills the days left at the new price (or puts a downgrade's difference into client credit, when that is on).
Clients can ask for it from their service; you approve or decline under Services → **Upgrade requests**.

Picking another **Product** in the service form instead changes the label (when it was the old product's name) and
the package with it, but not the price. Saving a new package on an active or suspended account also sets it on the
server; when the server refuses, nothing is saved.

## Changing prices

To raise (or lower) prices for existing clients, use **Change price**: on one service (Price menu), on several in the
Services list, on a product or on a TLD. Choose the current price plus a percentage or an amount, or the product's
current price, and the date it starts. The date must be at least Settings → Automation → Price change notice ahead (30
days by default), so clients hear in time. Each client gets one **Price Change Notice** email listing their services,
and the client area shows the coming price. Payment notices already issued keep the old price.

Next: [Servers](04-servers.md).
