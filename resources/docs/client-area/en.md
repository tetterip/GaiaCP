## Logging in

Log in with your email address and your password. If you forget the password, press "Forgot password?" on the login page and we email you a link to choose a new one. The link works once.

<!-- if:google_login -->
If your email address is a Google account, you can also press **Continue with Google** on the login page instead of typing your password.
<!-- endif -->

<!-- if:email_link -->
Instead of the password, you can press **Email me a sign-in link**: we email you a link that works once, for 15 minutes. Open it, then press **Log in** on the page that opens.
<!-- endif -->

<!-- if:passkeys -->
**Passkeys** log you in with your fingerprint, face or screen lock instead of your password. Add one on each phone or computer in your profile with **Add a passkey on this device**, then press **Log in with a passkey** on the login page. The login page marks the way you logged in last on this device with "Last used". It asks for your password first if you logged in more than 10 minutes ago, and we email you each time a passkey is added. Resetting your password removes all your passkeys.
<!-- endif -->

Your profile (the menu with your name, at the bottom of the menu or at the top right) changes your email address, phone number, language and password, and can turn on two-factor authentication for extra safety. A new email address asks for your password and counts once you open the link we email to it; until then you log in with the old one.

<!-- if:notifications -->
The **bell** at the top of the page tells you what happened since you last looked: a new payment notice, a payment reminder or overdue notice, a payment we received, a service that is ready, suspended or ended, a domain about to renew, a new price, our answer to your ticket or to a request. A number on it shows how many you haven't read; press one to open its page. Swipe one left or right to remove it, with your finger or by dragging it with the mouse. To stop them, turn off **Notifications** in your profile. We still email you as before.

<!-- endif -->
<!-- if:email_history -->
**Email history**, in the same menu, lists the emails we sent you, newest first: press one to read it again. Emails with a password or a sign-in link are listed without their text; use "Forgot password?" on the login page instead.

<!-- endif -->
**Devices and sign-ins**, in the same menu, lists the browsers signed in to your account and your recent sign-ins, wrong passwords included. Press **Log out** next to a device you don't use any more, or **Log out other devices** to sign out everywhere but here. If you see a sign-in you don't recognise, change your password too.

<!-- if:cookies -->
"Cookie settings" at the foot of every page shows the cookie choice again, so you can change it.
<!-- endif -->

<!-- if:welcome_tour -->
The first time you log in, a short tour shows what you can do here. The menu under your name → **Tour** shows it again.
<!-- endif -->

## Home

Home shows what you have to pay, with a **Pay** button on each payment notice (or one line saying everything is paid), your services with a button that logs you in to the control panel of each hosting account, and what renews next; a domain that will not renew automatically is marked there. Our announcements, such as planned work on your server, appear at the top of Home while they apply. When something waits for you (a payment notice past due, a suspended service, an answer to your ticket, a quote, an SSL certificate to validate, a domain about to end, an account close to its limit), Home lists it first under **Waiting for you**, each with the button that settles it. The **Support** card shows your open tickets and whose turn it is, and you can search for a domain name right from Home. Until you have a first service, Home shows **Start here** with our popular products.

## Services and domains

**Services** lists your hosting and other services with their status, price and next due date. The menu splits them into **Hosting** and **Other services**. A hosting account's page shows its billing cycle and has an **Open website** button. **Domains** lists your domains with their expiry date, nameservers and whether they renew automatically. When you have services in more than one status, the buttons above each list show only those in one status (Active, Suspended, …), with how many there are. Work done once, such as moving your website, is billed once and shows as **Completed** after you pay it.

The buttons above each list also pick out what needs a look: on **Domains**, those expiring soon, those that will not renew automatically and each extension (.gr, .com, …) when you have more than one; on **Other services**, each kind of service. Domains and services are listed with the one due first on top. A number next to **Payment notices**, **Hosting**, **Other services** or **Domains** in the menu means something waits for you: unpaid notices, suspended services, or domains ending soon that will not renew automatically. The small grey number at the end of the **Hosting**, **Other services** and **Domains** lines is simply how many you have there. In **Domains**, each domain shows its nameservers under its name, and one ending within 30 days shows how many days are left under its due date. Tick several domains to change their nameservers or turn auto renew on or off for all of them at once (when we let you change them).

<!-- if:hosting -->
On an active hosting account you can:

<!-- if:hosting_login -->
- **Log in to control panel** (cPanel or Plesk) without typing its password: the button opens it in a new tab.
- Use the **Quick shortcuts** (on cPanel and Plesk) to open a page of the control panel directly, such as email accounts, the file manager or databases, already signed in.
<!-- endif -->
<!-- if:hosting_usage -->
- **See how much disk space and bandwidth it uses** this month, against what your package allows.
<!-- endif -->
<!-- if:hosting_wordpress -->
- **Manage WordPress** (on cPanel and Plesk): the **WordPress** part lists your WordPress sites, and **Log in to WordPress** opens a site's dashboard already signed in. **Install WordPress** adds a new site on your domain, or in a folder of it, with the administrator name and password you choose; it appears in the list after a minute or two.
<!-- endif -->
<!-- if:hosting_uptime -->
- **See the server's uptime**: how much of the last 30 days and 24 hours the server your account is on was up. In the Hosting list, a dot before the domain shows the server's state now: green while it works, red while it doesn't respond, orange during maintenance. Point at it to see the last 30 days' uptime.
<!-- endif -->
<!-- if:vps_power -->
- **Start, shut down or restart a VPS** with the buttons on its page. Shut down and Restart stop the programs running on it, so save your work first. To use its console, press **Log in to Proxmox VE** and sign in with the username and password of the service (realm "Proxmox VE authentication server"): you see only your own VPS.
<!-- endif -->
- **See your VPS's details** on its page: its IP address, whether it is running, its processors, memory and disk size, and the user to log in with inside it (SSH or the console), with the password of the service.
<!-- if:hosting_password -->
- **Change the password** of the account. Use at least 10 characters with capital and small letters and numbers.
<!-- endif -->
<!-- endif -->

To move a service to a bigger or smaller package, press **Upgrade / downgrade** on its page and pick the new one; each shows its price for your billing cycle. Once we approve it, the new package applies at once and the new price from your next due date (we may also send a payment notice for the rest of the current period). We confirm by email; until then the page shows the request and **Withdraw package change request** takes it back.

<!-- if:orders -->
When add-ons are available for a service (such as daily backups), press **Add an add-on** on its page and pick one; each shows its price for your billing cycle and what you pay now. You pay now only for the days until the service's next due date (plus any setup fee), and from then on the add-on renews together with the service, on the same payment notice. The payment notice opens right away; the add-on becomes active once it is paid, and the page lists it under **Add-ons** (with a link to the notice while it waits).

<!-- endif -->
To stop a hosting account or another service, press **Request cancellation** on its page. Say why if you like, and choose whether it ends **at the end of the billing period** (you keep using it until its next due date) or **immediately** (the account and its files are deleted). If you have a domain with the same name, you can also ask us not to renew it. We confirm by email once we have carried it out; until then the page shows the request and **Withdraw cancellation request** takes it back. For a domain, turn auto renew off instead.

When we change the price of a service, we email you in advance, and its page shows the new price under **Price** with the date it applies from (for example *From 01/12/2026: €66.00*). Renewals due before that date keep the current price, and payment notices already issued do not change.

<!-- if:incident_notice -->
If a server your hosting is on has a problem or is in maintenance, a notice at the top of every page says so and names the services affected. It goes away by itself once everything works again, so there is no need to contact us about it.

<!-- endif -->
<!-- if:ssl -->
An **SSL certificate** is ordered for the domain you give when you order it, once it is paid. Its page shows what to do to prove the domain is yours (the certificate authority checks this before it issues anything), and we also email it to you:

- **DNS record (CNAME):** add the record shown (name, type and value) to the domain's DNS zone.
- **File on the website:** create the file shown, with exactly its contents, so that it opens at the address shown.
- **Email to the domain's administrator:** open the link in the email sent to admin@ (or the address chosen) and approve.

When the domain is a hosting account you have with us, we do this for you: its page says it is already in place, and once the certificate is issued we install it on that account too, so there is nothing to download or install.

**Change validation** picks another way (or another approval address) and **Check again** asks the certificate authority to look now (**Send the approval email again** when it is by email). Once the certificate is issued we email you, and **Download certificate** gives a zip with the certificate, the CA bundle and, when we made it, the private key, ready to install on the server. A certificate lasts at most 200 days, so while your service runs we issue the next one before each ends: you validate the domain again each time and download the new certificate.

<!-- endif -->
<!-- if:domains -->
On an active domain registered through us you can:

<!-- if:domain_nameservers -->
- **Change the nameservers** (2 to 4). The change goes to the registry at once; the internet sees it within a few hours.
<!-- endif -->
<!-- if:domain_epp -->
- **Get the EPP code** you need to move the domain to another provider. For some domains it is shown on screen; for others it is emailed to the domain owner's email address. For others you request it, and we email it to you.
<!-- endif -->
<!-- if:domain_auto_renew -->
- **Turn auto renew off or on.** With it off, you get no more payment notices for the domain and it ends on its due date.
<!-- endif -->
<!-- if:domain_contacts -->
- **Change the contact details** (owner, administrative, technical and, for some domains, billing contact) as the registry has them. **Use my account details** fills a contact in from your profile and **Same as the owner** copies the owner's. Some registries (such as .gr) don't allow changing the owner's name this way: contact us for that.
<!-- endif -->
<!-- if:domain_child_nameservers -->
- **Register private nameservers** named after your domain (such as ns1.yourdomain.gr) with their IP address, change their IP or delete them.
<!-- endif -->
<!-- if:domain_lock -->
- **Lock or unlock the domain** (registrar lock). A locked domain can't be moved to another provider; unlock it only just before a transfer. Not every registry has a lock.
<!-- endif -->
<!-- endif -->

## Payment notices and payments

When a service is due we send you a **payment notice** by email, with how to pay. It is a payment notice, not a tax invoice. **Payment notices** lists them all: open one to see its lines, print it or save it as a PDF. The buttons above the list show only the unpaid, paid or overdue ones. **Payments** lists the payments we have recorded. After you pay, the notice shows as paid once we record your payment.

<!-- if:invoices -->
When we issue invoices, a paid payment notice also gets an **invoice**: we email it to you as a PDF, the paid notice has a button to download it, and **Invoices** (under Billing) lists them all. A **credit note** there, with a negative total, undoes an invoice, for example when a payment is returned.
<!-- endif -->

<!-- if:pay_card -->
To pay by card, open an unpaid payment notice and press **Pay by card**. You pay on Stripe's secure payment page (we never see your card details), and the notice shows as paid as soon as the payment goes through.
<!-- endif -->

<!-- if:pay_paypal -->
To pay with PayPal, open an unpaid payment notice and press **Pay with PayPal**. You approve the payment on PayPal's own page, with your PayPal balance or a card, and the notice shows as paid as soon as PayPal confirms it.
<!-- endif -->

<!-- if:pay_bank -->
To pay by card through our bank, open an unpaid payment notice and press **Pay by card** with the bank's name. You pay on the bank's own secure page (we never see your card details) and the notice shows as paid as soon as the bank confirms the payment. Some banks also need your address, city, postcode and country filled in under your profile, to check the card.
<!-- endif -->

<!-- if:pay_iris -->
To pay by IRIS, open an unpaid payment notice and press **Pay with IRIS**. It shows our QR code and IRIS number with the amount: in your bank's app choose IRIS, scan the code or enter the number, and write the notice number as the reason. The notice shows as paid once we see the payment in our account. Once you have paid, press **I've paid** in the same window so we know to look for it; the notice then says when you told us.
<!-- endif -->

<!-- if:pay_online_menu -->
When there is more than one way to pay a notice, it has one **Pay online** button: press it and choose how to pay from its menu.
<!-- endif -->

<!-- if:credit -->
## Quotes

When we send you a quote, you get an email with a link to it, and **Quotes** (under Billing) lists the ones we sent you, with their first payment and how long they are valid. Press one to open it: you can print it there. **Accept** places the order at the quote's prices (with our Terms of Service, when we ask you to accept them), and its payment notice is emailed to you with how to pay. **Decline** tells us you don't want it; saying why helps us. Once its date has passed a quote can't be accepted: reply to our email and we will send you a new one.

## Credit

**Credit** shows your credit balance and its history. While you have credit, the menu shows the amount in grey next to **Credit**. To add funds, press **Add funds** and enter an amount: we create a payment notice for it, which you pay like any other. Once it is paid, the amount is added to your credit. You can add funds once you have an active service.

Credit pays your payment notices one line at a time: a line (a service's renewal) is paid only when your credit covers all of it, and anything it doesn't cover stays on the notice to pay as usual.
<!-- if:credit_auto -->
We use your credit automatically on new payment notices, and on unpaid ones when you add funds.
<!-- endif -->
<!-- if:credit_manual -->
To use it, open an unpaid payment notice and press **Pay with credit**.
<!-- endif -->
<!-- endif -->

<!-- if:affiliates -->
## Affiliates

**Affiliates** (under Billing) lets you earn by recommending us. Press **Join the affiliate program** to get your own link, and share it. When someone opens your link and signs up within the days shown there, they become a client you referred.

For each client you referred, you earn the percentage shown on the page of the first payment of each service they order, without tax; renewals earn nothing. A commission first waits (**Waiting**), so that a payment refunded in that time cancels it, then it is added to your **Credit** and pays your own payment notices. The page also shows how many visits and sign-ups your link brought.
<!-- endif -->

<!-- if:orders -->
## Ordering

**Domain search** (in the menu, after Domains) finds a name for you: type it (myshop, or myshop.gr) and you see it with each ending we register, whether it is free or taken, and its price. **Add to cart** puts a free one in the cart (**With SSL** adds a certificate for it too, when we offer one); for one that is yours but somewhere else, **Mine: transfer it** opens the order for the transfer. You may be asked first to confirm that you are not a robot. “Probably available” means the registry could not be asked right then; we check it again when we register it. When we offer it, **Suggest other names** below the results lists free names close to yours, suggested by AI, with the same ending. No name yet? When we offer it, describe your business in a few words in the same box (such as “a pastry shop in Thessaloniki”): AI suggests free names for it, each with its price. What you type is sent to the AI service, without email addresses or phone numbers.

<!-- if:domain_spotlight -->
The endings most clients choose (such as .gr and .com) come first, as larger cards, and their prices show under the search box before you search.
<!-- endif -->

<!-- if:domain_prices -->
**See the prices of every domain ending** under the search box lists each ending we sell with its price to register, transfer and renew.
<!-- endif -->

**Order** shows what you can order; **Order a new service** above your Services, open it too (**Order a domain** above your Domains opens the domain search). When we sell several kinds of service, first choose the kind (such as shared hosting or a VPS, or domain names), then a package: **Compare packages** below them shows what each one includes side by side, with its price for each billing period, and its **Choose** buttons pick a package too. Badges by a package's name (such as Popular or New) point out what we recommend or what is new. Choose a service and its billing period, and any options it offers (such as a location or extra IP addresses); each option shows what it adds to the price. Add-ons for it (such as daily backups) can be ticked below; they are on the same payment notice and renew together with it. For hosting, say whether you already have the domain, want to register a new one or move one you have elsewhere (you need its EPP code). You can also order a domain on its own, with an SSL certificate for it when we offer one (tick it below the domain). Once you type a domain to register or transfer, you see by it whether it is free; a taken domain can only be transferred, and one not registered yet only registered.

Press **Add to cart** and the cart opens from the side of the page, so you can go on choosing; the cart icon at the top of every page opens it too, with how many items are in it. There you can change an item's billing cycle or how many years a domain is registered for, with the price of each choice, or take it out with the bin. **Checkout** opens the **Cart** page, where you add a note and place the order; **Order something else** adds more, such as two domains and three hosting plans. Everything in the cart becomes one order with one payment notice.

If you have a **coupon code**, type it in the cart: you see what it takes off before you place the order (a link with a code fills it in for you). A coupon may lower only the first payment or every renewal too, and it never lowers a setup fee.

What is **on sale** shows a Sale badge and its normal price struck through. The sale price is for the first period of what you order while the sale runs; renewals are at the normal price. A coupon may not lower a sale price further.

A package marked **Out of stock** can't be ordered until we have more. Some packages, such as a free trial, can be ordered only a few times by each client: if you already have as many as allowed, the order page tells you.

<!-- if:terms -->
Before you place it, read our Terms of Service (the link next to the box) and tick **I accept the Terms of Service**.
<!-- endif -->

When you place the order, we email you its payment notice. We set the services up as soon as the order is ready, and check and register the domain then.
<!-- endif -->

## Your details

Your name, company, VAT details and address appear on your payment notices and as the owner of your domains. You can ask to change them from your profile; we look at the change and approve it. Your phone changes at once, and so do the extra details we may ask for under More details.

Our news and offers end with a link to stop them; emails about your services, payment notices and reminders keep coming.

<!-- if:whois -->
## WHOIS

**WHOIS** in the menu looks up a domain name: whether it is registered, with which registrar, when it was registered and when it expires, its statuses and its nameservers. The owner's contact details are not shown. When the name is free, **Register it** takes you to the domain search.
<!-- endif -->

<!-- if:knowledge_base -->
## Knowledge base

Under Support → Knowledge base you find answers to common questions, grouped by subject. Type a few words in the search to find an article; it finds them with or without accents. At the end of each article, tell us whether it helped.
<!-- if:tickets -->
While you write the subject of a new ticket, articles that may already answer it show under it.
<!-- endif -->

<!-- endif -->
<!-- if:downloads -->
## Downloads

Under Support → **Downloads** you find files we share with you, such as guides and software, grouped by subject. Some are there only while you have a certain service. Press **Download** to save one.
<!-- endif -->
<!-- if:tickets -->
## Support tickets

Under Support → Tickets, **Open a ticket** to ask us anything: choose the department and the service it is about, write your question and attach files such as screenshots. We answer on the ticket and by email; press **Reply** on it to write back. Close it when you need nothing more. A closed ticket opens again if you reply, and one we answered closes by itself when we hear nothing from you for a few days. The grey number next to **Tickets** in the menu is how many of your tickets are not closed; a coloured one, how many we answered and wait for you.
<!-- endif -->

<!-- if:urgent_tickets -->
If a service of yours stopped working (your website or email is down), switch on **Urgent** when you open the ticket and choose that service: we are told at once. Urgent tickets are a few each month, so keep them for what can't wait; the form shows how many you have left.
<!-- endif -->
<!-- if:ticket_mail -->
You can also answer our ticket emails from your own mailbox: your answer is added to the ticket, with its attached files. An email you send to our support address opens a new ticket.
<!-- endif -->

<!-- if:announcements -->
## Announcements

Under Support → Announcements we post news about our services: new services, price changes and planned maintenance, newest first.
<!-- endif -->
<!-- if:server_status -->
## Server status

Support → Server status shows whether our servers work right now, with a mark for each of the last 30 days and 24 hours: a green circle when it worked, a yellow triangle when it had problems, a red upside-down triangle when it was down. When one has a problem, it is at the top with what we know about it.
<!-- endif -->
<!-- if:contact_page -->
## Contact us

Support → Contact us has our address, phone, email and opening hours, as we fill them in. Press a phone number or an email address to call or write, and **Open in maps** to find us.
<!-- endif -->

## Questions

Write to us at {company_email}.
