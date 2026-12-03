# Drypp Integrated MVP

Laravel 12 application extending the existing Drypp email-marketing platform with the first hosting-commerce experience.

## What's included in this iteration

- Public Drypp homepage and service overview.
- Existing email-marketing authentication and campaign application retained.
- Authenticated customer hosting dashboard.
- Hosting package catalogue and order creation.
- Persistent guest and customer carts for domain registrations and hosting, with one combined order and Paystack checkout.
- Admin hosting control centre for servers, capacity, package resource limits, free-website eligibility and domain markup rules.
- Per-server and per-package capacity reservations while orders await payment.
- Paystack payment initialization and server-side verification callback.
- Hosting account records created as `pending_provisioning` after verified payment.
- Lead-generation landing page, ready for a permitted data-provider integration.

## Installation (Windows / XAMPP or Linux)

1. Extract this ZIP into a new project directory. Do not overwrite a live deployment before testing.
2. Copy `.env.example` to `.env`.
3. Configure `APP_URL`, database settings and mail settings in `.env`. Do not use production credentials from the previously uploaded archive.
4. Run `composer install`.
5. Run `php artisan key:generate`.
6. Create the MySQL database and configure `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD`.
7. Run `php artisan migrate --seed`.
8. Run `npm install` and `npm run build`.
9. Run `php artisan serve` and open the local URL shown by Artisan.

### Local administrator

The existing seed creates `admin@drypp.com` with password `password` for local development only. Change it immediately and do not use this credential on a public server.

## Provider integration status

- **Paystack:** hosted checkout initialization, server-side transaction verification, signed webhook verification, idempotent payment/service creation, and transaction records are implemented. Configure `PAYSTACK_SECRET_KEY` and test using Paystack test credentials before accepting real money. Set `PAYSTACK_CURRENCIES` explicitly to currencies confirmed on the merchant account; the sample `.env.example` enables NGN and USD, while the code fallback still includes NGN and USD if the variable is omitted. Confirm USD is enabled for the merchant account in Paystack. If callback or webhook verification is interrupted, safely reconcile with `php artisan paystack:reconcile <reference>`; do not ask customers to pay again.
- **Marketplace cart:** guest carts use random server-side session tokens and merge into the customer's cart at login or registration. Prices are calculated from the USD catalogue and rechecked with Porkbun before order creation. NGN checkout uses the configured USD-to-NGN display rate and is available only when NGN is enabled in `PAYSTACK_CURRENCIES`. Apply pending migrations with `php artisan migrate` before deploying this workflow.
- **Porkbun:** one API client handles availability, pricing, registration, renewal, domain lookup, contacts, nameservers, DNS records and gated transfers. After payment, customers submit registrant details and explicit consent from My Services; details are encrypted at rest. Registration rechecks availability, TLD API eligibility and the saved registrar-price snapshot, uses an idempotency key, records expiry, and updates the customer service record. Domain renewal checkout revalidates the registrar quote and stores the paid price snapshot before Paystack-verified renewal fulfillment. Ambiguous registration results are marked unknown; `php artisan porkbun:reconcile-registration <id>` only checks registrar state and never submits a new registration. Use sandbox credentials with `PORKBUN_SANDBOX=true` and Paystack test credentials for end-to-end testing; the app rejects a provider response that does not match the configured mode. Before production, set `PORKBUN_SANDBOX=false` and verify Porkbun API permissions, account credit, and that your account is authorized to register domains for customers. Domain transfers default to disabled (`PORKBUN_TRANSFERS_ENABLED=false`).
- **Verpex WHM/cPanel:** paid hosting orders are provisioned through the WHM connector. Hosting expiry is derived from the purchased billing-period snapshot when provisioning activates the account. My Services exposes live disk/bandwidth statistics through the WHM `uapi_cpanel` `StatsBar::get_stats` call and creates short-lived cPanel SSO sessions through `create_user_session`. Domain, email, database, FTP, File Manager, SSL, backup, and password tools are opened inside the customer's cPanel account; their availability is controlled by the cPanel plan and reseller permissions. WHM credentials remain server-side, SSO URLs are validated and never persisted, and Drypp records SSO launch attempts (cPanel records actions performed after sign-in). No live Verpex account or reseller permission was used for tests; validate the API token's `create_user_session` and `uapi_cpanel` permissions in the designated staging account before rollout. Hosting renewal currently opens a request to `SUPPORT_EMAIL`; it does not create a charge or renew an account automatically because the current connector does not verify per-account billing renewal with Verpex.
- **Expiry reminders and renewals:** domain renewals use the existing Paystack-verified checkout and Porkbun fulfillment. Daily scheduling creates persistent, duplicate-resistant reminder records for active domains and hosting at 30, 14, 7, and 3 days before expiry and on the expiry date. Run Laravel's scheduler continuously (`php artisan schedule:work`, or configure the host to run `php artisan schedule:run` every minute) and keep a persistent queue worker running (`php artisan queue:work`) for delivery. Reminder delivery errors are recorded and logged; cancelled or renewed services are suppressed when the queued reminder is handled. Hosting reminders are active, but paid hosting renewal checkout remains disabled until its Verpex billing/fulfillment policy is confirmed.
- **Administration and customer support:** the admin area supports customer/email and order/payment-reference search, itemized order and transaction review, individual service fulfilment, registrar records and read-only reconciliation, hosting account inventory with WHM suspend/unsuspend where the reseller API permits, and provisioning retry/reconciliation. Admins can create internal support tickets and notes, track refund requests and manual Paystack processing references, and send customer emails with delivery status. Sensitive mutations are admin-role protected and recorded in the admin activity log; support text and outbound message bodies are encrypted at rest. Refund entries do not call Paystack automatically.
- **Transactional email:** registration, email verification, order/payment updates, domain and hosting fulfilment, cPanel access details, expiry reminders, renewal confirmations, password reset, and support status updates use the transactional mail path. Commerce notifications are recorded in an encrypted, idempotent outbox and delivered by the persistent queue; the scheduler re-dispatches pending messages. Configure `MAIL_MAILER=transactional`, a verified sender in `MAIL_FROM_ADDRESS`, and an approved SMTP relay in `TRANSACTIONAL_MAIL_*` (SendGrid SMTP relay is the configured example). Keep provider credentials in the server environment and run both Laravel Scheduler and persistent queue workers in production. Generated WHM passwords are never emailed; customers receive their cPanel username and access through My Services.
- **Lead generation:** the customer-facing page is a placeholder. Automated sourcing and delivery require a selected authorized data provider, package definitions, privacy review and usage limits.
- **Free website offer:** eligibility is configurable per hosting package. The website delivery workflow/project tracker is a later phase.

Domain costs seeded in `DatabaseSeeder` are examples only. Replace them with verified costs before publishing prices. Porkbun registration uses the merchant account's USD credit; confirm account credit and pricing before enabling production checkout.

## Integration environment variables

```dotenv
PAYSTACK_PUBLIC_KEY=
PAYSTACK_SECRET_KEY=
PORKBUN_API_KEY=
PORKBUN_SECRET_KEY=
PORKBUN_SANDBOX=true
VERPEX_WHM_HOST=
VERPEX_WHM_USERNAME=
VERPEX_WHM_API_TOKEN=
SUPPORT_EMAIL=
```

Keep secrets only in the private `.env` file or deployment secret manager. The package intentionally excludes `.env`, `.git`, `vendor`, logs, local database files and the spreadsheet that was present in the uploaded archive.

## Validation performed

The focused Porkbun, WHM provisioning, and cPanel management feature tests cover payment and provisioning idempotency, ownership checks, safe cPanel SSO redirects, provider permission failures, and usage statistics using fake provider responses. PHP syntax checks pass for the integration files. Run the full Laravel test suite and staging checks against designated provider accounts before production deployment; live merchant currency/account capability and Verpex reseller permissions cannot be confirmed from repository tests.

## Production security and queue operations

- Set `APP_ENV=production`, `APP_DEBUG=false`, and `APP_URL=https://your-domain`. `APP_FORCE_HTTPS` and `SESSION_SECURE_COOKIE` default to enabled in production; leave them enabled. Local development may use `APP_DEBUG=true` and HTTP without changing these production defaults.
- HTTPS redirection uses the configured `APP_URL` host. If TLS terminates at a reverse proxy, set `TRUSTED_PROXIES` to the proxy's exact IP address(es), so Laravel can trust its forwarded HTTPS scheme. Do not trust arbitrary forwarded headers.
- Configure SendGrid Event Webhook signed-payload verification and set `SENDGRID_WEBHOOK_PUBLIC_KEY` to its public key. Unsigned, invalid, and stale webhook requests are rejected before message or SMTP status changes.
- The Supervisor example at `deploy/supervisor/drypp.conf` runs one persistent database queue worker with automatic restarts and log rotation. The worker timeout is 120 seconds and the database connection `retry_after` is at least 150 seconds. Adjust the project path and service user for the host, install it in Supervisor's configuration directory, then run `supervisorctl reread`, `supervisorctl update`, and verify it with `supervisorctl status`.
- Install `deploy/cron/drypp-scheduler` as the system cron entry, adjusting the path and service user. It runs `schedule:run` every minute. Do not also run `schedule:work`; scheduled tasks use `onOneServer()` and overlap locks, which require a shared cache store across application servers. After deployment, run `php artisan queue:restart` so workers load the new code.
- The scheduler preserves the existing email/marketing tasks and runs unpaid-order expiry, domain/hosting expiry reminders, pending Paystack verification, uncertain Porkbun registration reconciliation, and paid domain-renewal recovery. Events are locked to one scheduler and cannot overlap; all application servers must share the configured cache store. Renewal/reconciliation tasks are bounded and use provider verification or idempotent services; hosting renewal checkout remains unavailable until Verpex renewal fulfillment is supported.
- For paid hosting orders, a failed queue dispatch records the service as `provisioning_failed` without reversing payment. An authorized admin can retry provisioning from the admin provisioning page; this creates no payment attempt. Keep the queue worker monitored and inspect failed jobs with `php artisan queue:failed`; retry a job only after resolving its cause.
- Configure encrypted database and storage backups, retention, and restore drills in the hosting platform. Keep production credentials in its secret manager, not this repository. Use a production error-monitoring provider with secret/PII redaction and alerting for failed jobs, provider outages, and webhook failures.


### Hosting pricing note
The updated hosting catalogue seeds Standard Hosting ($30/year, 3 GB storage, 30 GB bandwidth, 10 email accounts, 2 databases), Business Hosting ($50/year, 6 GB storage, 60 GB bandwidth, 20 email accounts, 4 databases), and Professional Hosting ($100/year, 10 GB storage, 100 GB bandwidth, 40 email accounts, 10 databases). Currency selector values are illustrative display conversions, not live FX quotes. Verify and update exchange rates before launch. The existing payment flow must be updated and tested separately before accepting live USD charges.
