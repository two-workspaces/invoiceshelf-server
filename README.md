# Deploy and Host InvoiceShelf on Railway

[![Deploy on Railway](https://railway.com/button.svg)](https://railway.com/deploy/invoiceshelf-server?referralCode=sLjDXb&utm_medium=integration&utm_source=button&utm_campaign=invoiceshelf-server)

[InvoiceShelf](https://github.com/InvoiceShelf/InvoiceShelf) is an open-source invoicing app for freelancers and small businesses. It makes invoices and estimates as PDFs, records payments and expenses, bills on a schedule, and gives customers a portal of their own. This template runs the official image, pinned to release 2.4.9, with its own Postgres.

## About Hosting InvoiceShelf

- **Nobody else can claim it.** InvoiceShelf normally lets the first visitor set it up and become its administrator. Here the setup is finished with your own generated password before the site opens, and its addresses are closed for good.
- **Recurring invoices run by themselves.** The scheduler runs inside the service every minute. It creates the invoices that are due and marks late ones as overdue, with nothing to set up.
- **Your files stay.** Logos, receipts, backups and sign-ins are on a volume. Postgres has its own volume and is reachable only inside the project.
- **Clean PDFs.** Release 2.4.9 writes stray web server text at the top of invoice, estimate and receipt PDFs, which some PDF readers may refuse. This template includes the fix from the upcoming 3.0 line.
- **A clear page instead of a crash loop.** If a variable is wrong, the volume is missing or Postgres doesn't answer, the domain says what to fix.

## Common Use Cases

- A freelancer who sends a few invoices a month and wants no per-invoice or per-client fee
- A small company billing customers in several currencies
- Monthly retainers and subscriptions, invoiced automatically
- Bookkeeping for several companies in one place, each with its own users and roles

## Dependencies for InvoiceShelf Hosting

- Postgres 17 (included)

### Deployment Dependencies

- [InvoiceShelf on GitHub](https://github.com/InvoiceShelf/InvoiceShelf)
- [InvoiceShelf documentation](https://docs.invoiceshelf.com/)
- [Template source on GitHub](https://github.com/two-workspaces/invoiceshelf-server)

### Implementation Details

**Before you deploy.** Put your own address in `ADMIN_EMAIL`, your company in `COMPANY_NAME` and your currency in `DEFAULT_CURRENCY` (a code such as `EUR`). InvoiceShelf doesn't let you change the company's currency once there is a customer or an item.

**Sign in.** When the deploy is done, open the InvoiceShelf service's domain and sign in with `ADMIN_EMAIL` and `ADMIN_PASSWORD` from the service's **Variables** tab. A password you change in InvoiceShelf stays changed. Giving `ADMIN_PASSWORD` a new value resets it, which helps if you are locked out. There is no public sign-up: add people under **Users**.

**Finish your company.** Add your address, tax number and logo under **Settings → Company Information**, and the date format under **Settings → Preferences**. They appear on every invoice.

**Email.** Until a mail server is set under **Settings → Mail Configuration**, nothing is delivered, even though InvoiceShelf reports an invoice as sent. [Railway allows outbound SMTP on the Pro plan and up](https://docs.railway.com/networking/outbound-networking). The Mailgun choice on that page doesn't work in release 2.4.9; use Mailgun's SMTP server instead. Without email you can still download each PDF and send it yourself.

**What customers can see.** The link in an invoice email opens that one invoice without a sign-in, for 7 days unless you change it under **Settings → Preferences**. Customers you give portal access sign in with their own password and see only their own documents. Everything else needs an account.

**Languages in PDFs.** Latin, Greek and Cyrillic text prints correctly, accents and currency signs included. Chinese, Japanese and Korean characters come out as empty boxes, and Arabic text comes out in the wrong order.

**Custom domain.** Add it to the InvoiceShelf service, then set `APP_URL` to it, such as `https://billing.example.com`, because links in emails start with it.

**The app key.** Keep a copy of `APP_KEY`. A new one signs everybody out.

**Backups.** **Settings → Backup** makes a zip with a database dump, and with your files if you choose the full one. It is stored on the same volume, so download it. A full backup also holds the service's settings with its passwords. [Volume backups](https://docs.railway.com/volumes/backups) work too.

**Updates.** InvoiceShelf's own updater is off, because a redeploy would undo it. When a new version of this template is deployed, the database is upgraded on start. Take a backup first. The 2.x line, which this template runs, gets only security fixes from InvoiceShelf, and only until 2027-09-01.

**Memory.** Measured on Railway with six people browsing and downloading PDFs at once: InvoiceShelf used up to 0.14 GB and Postgres up to 0.12 GB. It also runs with a limit of 0.5 GB for each. At that size, several people opening invoices of 500 lines at the same moment can get an error page; with 200 lines it was fine.

**Modules.** InvoiceShelf downloads modules without checking the server's TLS certificate, and a module's code can read all your data. Leave modules uninstalled unless you need one and accept that risk, and take a backup before you install it.

**What it sends out.** Opening **Modules** contacts invoiceshelf.com and sends it your site's address and InvoiceShelf version. If you set up automatic exchange rates, InvoiceShelf also asks the rate provider you chose.

## Why Deploy InvoiceShelf on Railway?

Railway gives InvoiceShelf an HTTPS address, keeps Postgres on a private network and redeploys without losing your data. There is no price per invoice, customer or user: you pay for the memory and storage the two services use.

This is an independent community template, not affiliated with the InvoiceShelf project. The wrapper is MIT licensed; InvoiceShelf is licensed under the AGPL 3.0, its source is in the links above, and the one line this template changes in it is in the template's `Dockerfile`.
