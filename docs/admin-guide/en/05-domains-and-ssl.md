# Domains and SSL

A domain in GaiaCP is a service of type Domain: it is billed, reminded and paid like any other service, and it has a
registrar side (expiry date, nameservers, EPP code) that GaiaCP reads and changes through the registrar's API.

## Registrars

Settings → Products & domains → **Registrars** holds your registrar accounts (super admins only). **Enom**,
**Namecheap**, **NameSilo**, **Openprovider** and **ResellerClub** are bundled plugins; **easy.gr** and **GoDaddy** are installed from
the plugin catalogue (Settings → System → Plugin catalogue), and others can be added as plugins. Add the account with its login (stored encrypted) and
press **Test with a domain**: it reads one domain's expiry and nameservers without changing anything. From SSH,
`php artisan gaiacp:registrar-check example.com` does the same.

Namecheap answers only this server's public IPv4 address once it is on the whitelist under Profile → Tools → API
Access there; NameSilo, Openprovider and ResellerClub answer only the IP addresses you allow in their API settings. GoDaddy gives API
access only to some accounts: check yours has it. Each has a **Sandbox** or **Test mode** switch for the registrar's test
environment.

Most registrars answer only the IP addresses you allow on your reseller account: allow your GaiaCP server's.

**Email Notifications** is there from the start for TLDs with no integrated registrar. It books nothing: each
register, transfer, renewal, nameserver change or EPP code request emails the admins what to do by hand. Its domains
are never synced, so enter their expiry date on the domain yourself.

## Domain pricing

Settings → **Domain pricing** lists each TLD you sell with its prices for 1, 2 and 3 years to **register**,
**transfer** and **renew** (leave a term empty to not offer it), and its **preferred registrar**. New orders, in the
admin and the client area, offer only the priced terms and pick the preferred registrar; you can choose another on the
order or on the domain. **Set preferred registrar** changes it for many TLDs at once.

Each TLD can also keep:

- the **registrar cost** per term: the list then shows your renewal margin (red when a term sells at a loss), and
  Reports → Domain profit shows revenue, cost and profit per TLD;
- **grace days**, a **grace fee** and a **redemption fee** for late renewals (see below);
- prices in other currencies, or follow the exchange rate;
- a **sale**: lower register and transfer prices between two days (Sale from / Sale until) for domains ordered then,
  for their first term; renewals stay at the renew price. Clients see the normal price struck through on the order
  page, the domain search and Domain prices; the day after the sale the normal prices are back by themselves.

### Import from a registrar

**Import from registrar** (top of Domain pricing) reads what a registrar charges for each TLD, like WHMCS's TLD
import. It shows only for registrars whose plugin can tell its prices: easy.gr lists every TLD it sells (each for its
shortest term, e.g. 2 years for .gr); Enom is asked about the TLDs you name (at most 50) or else the ones it is the
preferred registrar of, and gives 1-year prices in USD, so USD must be under Settings → Currencies. Namecheap,
NameSilo and Openprovider list every TLD at 1-year prices (USD; Openprovider in your account's currency).

1. Pick the registrar and the **markup**: a percentage, plus a fixed amount, rounded up to the cent, to a whole amount
   or to .99. Choose whether TLDs already on the list get only the new **cost** (the default) or a new price from it
   too, whether this registrar becomes their preferred registrar, and whether new TLDs are offered at once.
2. Tick the TLDs to import. Each shows the cost to register / renew / transfer, the price it would get and its price
   now. The TLDs already on the list are ticked.

New TLDs get the registrar as their preferred registrar and prices from the cost and the markup (the redemption fee
too, when the registrar gives one). The import is in the activity log.

Settings → Domains → **Update registrar costs daily** keeps the costs current every night at 04:15, for the TLDs each
registrar is the preferred registrar of. It never changes your selling prices or adds TLDs: when a TLD starts to sell
for less than it costs, the bell rings for the admins of products and domain settings.

## Domain settings

Settings → Products & domains → **Domains**:

- **Default nameservers** for new registrations.
- **Spotlight TLDs**: up to 8 of the TLDs you offer (such as .gr and .com), in the order you want; drag a TLD to
  move it. The domain search checks them first and shows them as cards above the other endings, each with whether it
  is free, its price and Add to cart; the domain the client typed is the first card. Their prices also show under the
  search box (search page and public home page), Domain prices lists them first, AI names from a description use the
  first two, and Domain pricing marks them with a star. Empty: every ending is listed the same way.
- **Auto renew new domains**: the default of each domain's Auto renew switch. A domain that doesn't auto renew gets no
  payment notices and is marked Terminated on its due date.
- **Renew at the registrar when a payment is recorded** (on by default). Off, a payment only moves the due date.
- **Free domains renew only with active hosting**: a domain priced 0 is renewed by the daily run while the client
  still has hosting on it.
- **Update registrar costs daily**: see Import from a registrar above.
- **Allow IDN domains**: names in Greek or other letters.
- **Charge grace and redemption fees**: once the expiry has passed, the domain's unpaid notice gets the TLD's grace
  fee, and the redemption fee on top after its grace days.
- **SSL with domains**: offer an SSL certificate product with domains ordered on their own, with a discount on its
  first period.

## Working with a domain

**Services → Domains** lists your domains with their registrar expiry next to their due date; the expiry turns red
when it falls before the due date. It opens on the active domains and those in **Quarantine** (expired but still
inside the TLD's grace days), soonest due first; the rest are under **All**. On a domain's page:

- **Registration** says what happens when it is set up: **Register**, **Transfer in** (with the EPP code), or
  **Registered elsewhere (track only)** for a domain at a registrar GaiaCP doesn't manage, which is billed but never
  renewed or synced. Once active, Register reads as "At the registrar".
- A domain that is already in your registrar account when its order is set up is never taken for the client's: it stays
  pending and the Module queue says why. If it does belong to this client, open **Register domain** or **Request
  transfer** in the Registrar menu and turn on **Use the domain that is already there**: it is linked as it is, and
  nothing is asked of the registrar.
- The **Registrar** menu registers or transfers a pending domain, **syncs** the expiry and nameservers, **changes
  nameservers** and gets the **EPP code** (Enom and NameSilo email it to the domain owner instead; Namecheap's API gives none, so get
  it in your Namecheap account). **Send EPP code** emails the client a code you read elsewhere, with the Domain EPP
  Code template; the code is not stored or logged. Where the registrar offers
  them it also edits the **contact details**, **private nameservers** (ns1.the-domain) and the **registrar lock**.
- **Auto renew** is in the Automation section.

The domain's registrant is the client: their name, company and structured address on the client form go to the
registrar, so keep them complete.

### Renewals

**Recording a payment on an active or suspended domain renews it** at its registrar for one billing cycle. The payment
stands even if the renewal fails: you get a notice and the error is in the Activity log, so renew it by hand once the
problem is fixed. A domain's first payment after registering doesn't renew it again (registering covers the first
term). Before renewing, GaiaCP reads the domain's expiry at the registrar: when it already ends at the end of the
paid period (within 7 days), for example because you renewed or registered it by hand or it came from WHMCS with an old
expiry date, it isn't renewed again. When the expiry can't be read, nothing is renewed and the renewal waits in the Module
queue. Reversing or refunding a payment doesn't undo a renewal: the Reverse window says so for a domain.

Every night at 04:00 GaiaCP reads every domain's expiry date and nameservers. The sync never moves the due date: if a
domain was renewed elsewhere, change the due date yourself. The admins' daily summary lists syncs that changed
something or failed.

Clients can change nameservers, get the EPP code and turn auto renew on or off from their domain page, each behind its
own switch under Settings → Client area. For a domain at Namecheap, whose API gives no code, the client presses **Request EPP
code** instead: the admins get the bell and an email, and one of them sends it with **Send EPP code**. They also get a **Domain search** that checks names with the registrar (or
public RDAP / DNS records) before they order.

## SSL certificates

SSL certificates are sold through the **GoGetSSL** plugin (off by default):

1. Switch it on under Settings → System → Plugins and fill in Settings → **GoGetSSL**: your API username and password and how
   new certificates are validated by default (DNS record, a file on the website, or email). **Test connection** shows
   your balance. Orders are paid from your GoGetSSL balance, so keep it topped up. There is no test system: to try an
   order, buy the cheapest certificate and cancel it within its refund days.
2. Make a product of type **SSL certificate**, pick its certificate and price it per cycle. The certificate's shortest
   period must fit the cycle.
3. Once the service is set up (on payment, by default), GaiaCP makes the key and CSR, orders the certificate and
   emails the client how to validate the domain. The service's **SSL** menu lets you order it by hand (with the
   client's own CSR if they have one), check it, change the validation, download, reissue, renew or cancel it.
4. Every hour GaiaCP looks for issued certificates and emails them to the client. Certificates now last at most 200
   days, so inside a longer order the next one is issued 30 days before the current one ends, and the next period is
   ordered 30 days before the order ends when the service is paid beyond it.
5. When the certificate's domain is the client's own hosting account on one of your cPanel or Plesk servers, GaiaCP
   does the validation itself: on cPanel it puts the file in the website's `.well-known/pki-validation` folder, on
   Plesk it adds the DNS record to the subscription's zone (that only helps when the domain uses the server's
   nameservers). The client gets no validation email then. Once the certificate is issued, GaiaCP installs it on that
   account and the website uses it; **SSL → Install on hosting** does it again by hand. This needs the private key
   that GaiaCP made (not the client's own CSR) and can be switched off under Settings → Domains → **Set up
   certificates on our own hosting**.

Next: [Billing](06-billing.md).
