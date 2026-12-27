# Changelog

Every version of this plugin, newest first. The version is in `plugin.json`; it ships with GaiaCP.

## [1.4.2] - 2026-12-26

- Another IMAP server needs its password typed again: the saved one is used only with the server it was saved for, also
  by Test connection

## [1.4.1] - 2026-11-22

- Ships with GaiaCP as a bundled plugin, so it is never uninstalled; it stays off until you switch it on

## [1.4.0] - 2026-11-20

- An answer joins its ticket by the ticket's secret code in the email's In-Reply-To / References (the ticket emails now
  carry it in their Message-ID), not by the ticket number alone: on "Unless the mail server found the sender forged", an
  email with a client's address and [T-000123] in the subject could be written into that client's ticket by anyone who
  guessed the number. The number in the subject (or the headers of a ticket email sent before) still joins when the mail
  server confirmed the sender; otherwise the email opens a new ticket
- A message from a sender the mail server didn't confirm shows **Sender not confirmed** on the admin's ticket page
- **Our mail server's name**: with the name your mail server writes at the start of its Authentication-Results header,
  only that header can confirm a sender, so a "pass" header the sender wrote into the email counts for nothing, even
  when the mail server adds none of its own. Empty, the topmost header counts as before

## [1.3.1] - 2026-11-07

- Test connection says "1 unread email" or "3 unread emails" in every language, instead of "email(s)"

## [1.3.0] - 2026-11-04

- **Email counts as from the client** starts on "Only when the mail server confirmed the sender": anyone can write a
  client's address as the sender, and a mail server (or a provider's webhook) that adds no Authentication-Results
  header let such an email answer the client's ticket. A mailbox or webhook address set up before keeps the old
  "Unless the mail server found the sender forged" until it is changed there

## [1.2.0] - 2026-11-02

- A DKIM signature counts only when it is of the sender's own domain (or one inside it), and an SPF softfail counts as
  a fail: before, an email signed by any domain, or softfailing SPF, joined the client's ticket
- Settings → Email to ticket → **Email counts as from the client**: "Only when the mail server confirmed the sender"
  (DMARC, DKIM or SPF pass in the receiving server's own Authentication-Results header) for mailboxes whose server
  adds one

## [1.1.3] - 2026-10-26

- Translated into German, Spanish, French, Italian, Dutch, Polish, Brazilian Portuguese and Turkish (machine translated)

## [1.1.2] - 2026-10-25

- An email the receiving mail server marks as forged (DMARC fail, or SPF fail without a passing DKIM signature, in
  Authentication-Results) is from an unknown sender: it joins no ticket and opens none for the client of that address

## [1.1.1] - 2026-10-24

- Its settings page is under Settings → Support (Settings regrouped)

## [1.1.0] - 2026-10-24

- Receive by webhook: a mail provider (Mailgun, SendGrid, Postmark…) posts each email as raw MIME to a secret address
  (`POST /webhooks/ticket-mail/{token}`), and it becomes a ticket or an answer like one read over IMAP. Settings →
  Email to ticket makes the address (shown once, stored encrypted) or turns it off

## [1.0.0] - 2026-10-23

- Email to ticket: reads a support mailbox over IMAP every minute (no PHP imap extension needed). An answer to a ticket
  email joins its ticket (found by the ticket's email headers or [T-000123] in the subject, only from the ticket's
  client or sender); any other email opens a ticket, in the department whose address it was sent to. Quoted earlier
  text is left out, allowed files are attached, automatic replies are ignored and each sender may open a limited
  number of tickets an hour. Email from someone who is not a client opens a ticket without a client (an admin links
  one under Change), or is ignored. Settings → Email to ticket, with Test connection.
