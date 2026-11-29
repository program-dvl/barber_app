# Stripe subscription billing setup

Updated 2026-10-15. Applies to FR-01 and ADR-029/054/056/061/068/069. Run from the application root with the PHP version required by composer.lock. Existing subscriptions and invoices are preserved. Commands create catalog/delivery configuration, never charges or subscriptions.

## Correct route and credentials

This app uses **`/billing/webhooks/stripe`** for Business-owned SaaS subscriptions. Appointment payments use a separate `/payments/webhooks/stripe` route and signing secret. Do not substitute Larafast's example `/stripe/webhook` or run `cashier:webhook`: Cashier routes/listeners are intentionally disabled under ADR-029. The installed Stripe SDK and existing checkout, portal, signature verification, event journal and reconcilers are reused.

Use a dedicated environment/database for sandbox work. Configure `STRIPE_KEY=pk_test_…` and `STRIPE_SECRET=sk_test_…` locally/staging. Live deployments need that account's live keys. Never paste keys into tickets, source control or shell history. The publishable key is public; secret keys and `whsec_` values are private. Keep the existing APP_KEY when deploying.

Approved software pricing is USD, independent of the business's operating country/currency:

| Component | Monthly | Yearly, paid upfront |
| --- | --- | --- |
| Base: 1 location + 1 bookable staff | $29 | $290 |
| Each extra location | $19 | $190 |
| Bookable staff 2–5, each | $9 | $90 |
| Bookable staff 6–10, each | $6 | $60 |
| Bookable staff 11 onward, each | $4 | $40 |

The included allowance remains 100 text credits per bookable staff per month on supported destinations; verify actual delivery costs and routes before SMS launch. Paid text packs remain unavailable.

## Local development

Set these values in `.env` (USD commercial approval is recorded in ADR-056):

```dotenv
CAPACITY_PRICING_MODE=usd
CAPACITY_US_APPROVED=true
CAPACITY_BILLING_ENABLED=false
CAPACITY_SMS_PURCHASES_ENABLED=false
```

Then run:

```sh
php artisan config:clear
php artisan migrate
php artisan billing:verify-capacity-rates US --provision
```

`--provision` creates/reuses three managed products and six immutable, tax-exclusive licensed recurring prices, verifies all six remote amounts/cadences, and installs local rate cards in one transaction. No manual Price IDs are needed. Repeated runs reuse lookup keys. Explicit component Price IDs remain supported with `--apply`, which only reads Stripe. A changed commercial revision needs new immutable base prices; historical cards are retained. Keys from a different Stripe account/mode cannot reuse the database's old IDs during provisioning.

Install the official Stripe CLI if needed, then sign in to the same sandbox as the API keys:

```sh
brew install stripe/stripe-cli/stripe
stripe login
php artisan billing:configure-stripe-webhook --local
```

The last command prints the exact `stripe listen --events … --forward-to http://127.0.0.1:8000/billing/webhooks/stripe` command. Run it in a second terminal and leave it running. Change the forwarding port if your Laravel server uses another port. Copy the listener's **own** signing secret into `STRIPE_WEBHOOK_SECRET` in `.env`; a Dashboard endpoint secret will not verify CLI deliveries. Then set `CAPACITY_BILLING_ENABLED=true` and run `php artisan config:clear`. Start the app with `php artisan serve` and the frontend with the project-supported Node version. Restart persistent workers after configuration changes.

Local catalog setup was completed against the configured test account on 2026-10-11. The listener must still be running for automatic local renewal/event delivery. A prefix-valid secret by itself does not prove delivery.

## Deployed server

For a read-only readiness report after deployment, use:

```sh
php artisan billing:check-production --provider-read
```

It checks loaded live keys, recent signed-event journal evidence, declared jobs,
the authenticated account, enabled callback events/API family and all six mapped
prices using GET requests only. It changes no billing/Stripe records and sends
no notices. `--webhook-url=https://clipperdesk.com/billing/webhooks/stripe` can
inspect an explicit canonical callback. A configured secret alone is not proof
that it matches that destination; verify signed delivery separately. Do not use
a redirecting www callback. Later monthly API versions in the same named Stripe
release are additive and compatible; a different release family requires review.

[2026-10-31 production audit](../audits/2026-10-31-stripe-production/README.md)
records the test/live key and mapping mismatch, authorized configuration changes,
regression results and remaining live evidence.

When switching a populated deployment between Stripe accounts or modes, verified
historical cards can remain in the database. Confirm the effective selected Price
IDs after restarting configuration; successful installation alone does not prove
the catalogue selected the intended account's cards. The audited live deployment
pins its six live `CAPACITY_US_*_PRICE_ID` settings to preserve that selection
while retaining historical test cards. Never copy those live mappings to a test
environment. Inspect each selected Price against the current API credential.

1. Deploy source and built assets, keep the existing APP_KEY, back up the database, and apply additive migrations. Ensure HTTPS, `APP_URL`, non-debug production settings, queue workers and the scheduler are correctly configured.
2. Start with `CAPACITY_BILLING_ENABLED=false`. Set the intended Stripe account/mode keys, `CAPACITY_PRICING_MODE=usd`, `CAPACITY_US_APPROVED=true`, and `CAPACITY_SMS_PURCHASES_ENABLED=false`. Clear stale cached configuration.
3. Preview, then provision the approved catalog. Live catalog mutations require the explicit `--force` flag; preview never mutates Stripe.

```sh
php artisan config:clear
php artisan migrate --force
php artisan billing:verify-capacity-rates US
php artisan billing:verify-capacity-rates US --provision --force
php artisan billing:configure-stripe-webhook https://clipperdesk.com/billing/webhooks/stripe
php artisan billing:configure-stripe-webhook https://clipperdesk.com/billing/webhooks/stripe --apply --force
```

Use the actual deployed hostname if different. For a sandbox server, omit `--force`. Provisioning uses the current API account and mode; never copy test Price IDs to live. Do not replace this capacity catalog with the old Starter/Pro sync command.

4. For a newly created endpoint, the command writes its one-time signing secret to the reported **private recovery file** under `storage/app/private/stripe-billing-webhook-*.json` with mode 0600. Read it privately on the server and set `STRIPE_WEBHOOK_SECRET` in your deployment secret manager or `.env`. The command never prints or logs it. Existing managed endpoints are updated in place and keep their original signing secret; retrieve that endpoint's secret privately in Stripe if the recovery file is absent. Unmanaged or duplicate endpoints at the same URL are refused.
5. In Stripe Workbench → Webhooks/Event destinations, verify that this endpoint is enabled and belongs to the intended live/sandbox mode. The command selects exactly the checkout/subscription/schedule/invoice events consumed by `StripeWebhookProcessor` and pins the installed SDK's API version. No `*`, appointment events or legacy catalog listener events are necessary. If creation timed out or the recovery file is incomplete, inspect Stripe and recover/rotate that endpoint's secret before proceeding; do not create a second destination blindly.
6. Verify signed delivery receives HTTP 204, and a completed sandbox purchase projects the matching business's subscription and invoice once. Invalid signatures must receive HTTP 400. Resend the same event and verify no duplicate invoice/payment/access change. Use the sandbox counterpart of the deployment before live rollout.
7. Configure the Stripe account's branding, support/business identity, receipt emails and billing portal. The app already creates restricted management portal configurations for card/contact/invoice tasks, and a separate focused legacy plan-change portal. Keep generic quantity/currency/plan switching off: capacity changes use the app's reviewed flow.
8. Confirm tax posture and required registrations with the business owner. `CAPACITY_AUTOMATIC_TAX=true` enables Stripe Tax on new capacity Checkouts and retains it in schedules; it requires the Stripe Tax/account setup. This local run used `false`, so tax collection is **not certified**. Client prices disclose “before tax.”
9. Once the environment checks pass, set `CAPACITY_BILLING_ENABLED=true`, then rebuild config and restart workers:

```sh
php artisan config:cache
php artisan queue:restart
```

The normal scheduler must run every minute, for example with the appropriate PHP/application paths:

```cron
* * * * * cd /path/to/barber_app && php artisan schedule:run >> /dev/null 2>&1
```

Existing jobs handle lifecycle, notices, failed-event replay and Checkout recovery. Check worker/scheduler health and failed provider events. A browser success URL is never payment evidence.

## Forge scheduler and delivery verification

In the site's Overview application panel, enable **Laravel Scheduler**. Forge
creates the once-per-minute scheduler using the site's PHP version. This replaces
manually adding the example cron line above; keep only one scheduler per app.
Alternatively use Site → Processes → Scheduler → Add scheduled job, with the
site user, every-minute frequency and the actual active application's Artisan
path. Do not put the five leading cron fields in Forge's command field.

From Site → Commands, `php artisan schedule:list` should list:

- `billing:advance-lifecycle`: every five minutes;
- `billing:reconcile-provider-events`: every five minutes;
- `billing:reconcile-stripe-checkouts`: every five minutes;
- `billing:send-notices`: every minute.

The cron entry is not a shell command to run once and is not an environment value.
The scheduler runs trial lifecycle, notices and recovery. This app processes
signed subscription events immediately in the webhook HTTP request, journals
them idempotently and returns 204 only after processing succeeds. The scheduler
replays retained failed/pending verified events; it does not receive Stripe events.

If production uses an asynchronous `QUEUE_CONNECTION`, use the site's Queues
panel to run workers for that existing connection and queues `default,communications`.
Billing notices use the default queue; operational messages use communications.
With the current `sync` fallback, execution is synchronous and a queue worker is
not used. Do not switch to a queue backend without provisioning its storage.
Restart persistent workers after code/environment changes; `queue:restart` does
not create a missing worker.

After the endpoint command, privately obtain the **same live billing endpoint's**
`whsec_` value and save it as `STRIPE_WEBHOOK_SECRET` in Forge Environment. A local
Stripe CLI secret or an appointment-payment endpoint secret is different. Rebuild
configuration with `php artisan config:cache`, then restart persistent workers.

In Stripe live mode, open Workbench → Webhooks → the billing endpoint → Event
deliveries. A matching app-owned event must return 204 and project the expected
business subscription/invoice. Generic sample or unrelated-account events may
be ignored, so a success response alone is not financial projection evidence.
Resend the same event and confirm that records are not duplicated. Use the
sandbox deployment first, then an owner-authorized live payment smoke test.

An unsigned `{}` POST to the deployed `https://clipperdesk.com/billing/webhooks/stripe`
returned **HTTP 400** on 2026-10-12. This establishes public route reachability
and unsigned-request rejection, not the correctness of the live endpoint signing
secret, signed delivery, prices, scheduler, workers or payment projection.
No production environment or Forge configuration was changed by that check.

Sources: [Forge Laravel integration](https://laravel.com/forge/docs/sites/laravel),
[Forge scheduler](https://laravel.com/forge/docs/resources/scheduler),
[Forge queues](https://laravel.com/forge/docs/sites/queues),
[Stripe event delivery diagnostics](https://docs.stripe.com/webhooks#view-event-deliveries).

## Forge setup troubleshooting

If `billing:verify-capacity-rates US --provision --force` prints the rate preview
then refuses installation, check the loaded approval and server credential.
`--force` permits live catalog provisioning; it does not override commercial
approval or missing credentials. The command now identifies each missing
prerequisite without printing key values.

In Forge's Environment editor, set `CAPACITY_US_APPROVED=true` for the USD terms
approved in ADR-056 and configure `STRIPE_SECRET` with the intended account's
server-side key. `STRIPE_KEY` alone is the publishable credential and does not
satisfy this command. Keep `CAPACITY_BILLING_ENABLED=false` during setup.
After saving the environment, run from the active application release:

```sh
php artisan config:clear
php artisan billing:verify-capacity-rates US --provision --force
php artisan config:cache
php artisan queue:restart
```

The earlier generic “Approve the country rates and configure Stripe” message
means approval was false or the secret was absent in loaded configuration.
Cached configuration can retain either old value after an environment edit.

The `PDO::MYSQL_ATTR_SSL_CA` deprecation warning is independent of that refusal.
The database config uses `Pdo\Mysql::ATTR_SSL_CA` on PHP 8.4 and newer, preserving
the legacy constant on older PHP versions. Deploy this source fix before
rebuilding config; the existing `MYSQL_ATTR_SSL_CA` environment name and TLS
certificate setting are preserved. See the
[PHP driver documentation](https://www.php.net/manual/en/ref.pdo-mysql.php).
Then continue webhook setup and environment verification above before enabling
billing. These recovery steps do not certify a live deployment.

## Release verification

Before real customers pay, complete sandbox cases on the deployed environment: paid conversion, decline/3DS, duplicated/out-of-order signed events, pending upgrade payment/expiry, prorated increase, renewal reduction/yearly switch, cancellation/reactivation, invoice and portal recovery, and simultaneous requests on production MySQL. Check the same business's normalized records and entitlement limits against Stripe. Complete the approved live smoke test with the owner handling the actual payment. No real payment, refund or customer message was performed by this task.

Local evidence: six test prices verified, sandbox Checkout visibly opened with $56/month for 1 location + 4 staff, tenant/currency and recovery regressions passed. This does not certify live credentials, deployed webhook reachability, tax collection, MySQL parallel billing races, real SMS delivery or credit reversals. Paid SMS packs stay off until separate pricing/refund/dispute certification.

## Reference documentation

- [Larafast multi-tenancy Stripe setup](https://docs.larafast.com/multi-tenancy/pricing/stripe-setup)
- [Larafast base Stripe integration](https://docs.larafast.com/features/payments/stripe)
- [Stripe endpoint API](https://docs.stripe.com/api/webhook_endpoints/create)
- [Official Stripe CLI](https://docs.stripe.com/cli)

These references explain the provider primitives; the repository's Business ownership, route and event contracts above are authoritative for this app.

## Public pricing and signup preferences (2026-10-12)

The public calculator uses these same verified rates; it needs no separate Stripe
products or webhook. Deploy `2026_10_12_000001_save_capacity_signup_preferences`
with the usual `php artisan migrate --force` before serving the updated signup
and billing code. It adds two nullable quantity preferences and leaves old
intent/subscription/invoice values unchanged. See the
[public pricing contract](../modules/public-pricing.md).


## Progressive pricing upgrade (2026-10-12)

Revision `2026-10-12-progressive-1` requires new immutable Stripe Prices. Do not
edit the old staff Price or swap customers directly in Stripe Dashboard.

1. Deploy source/builds with the existing capacity billing gates. Preserve old
   rate cards, provider price IDs and snapshots. No new database migration is
   required for this pricing revision; existing signup migrations still apply.
2. Check the intended Stripe account/mode privately. Clear any six explicit
   `CAPACITY_US_{MONTHLY,ANNUAL}_{BASE,LOCATION,STAFF}_PRICE_ID` values pointing at
   the old revision. They must either be absent for managed provisioning or map
   to **new** prices for every component, including the unchanged base amounts.
3. Clear cached config. Preview with `php artisan billing:verify-capacity-rates US`.
   Provision/test with `php artisan billing:verify-capacity-rates US --provision`.
   Live provisioning requires the deliberately selected live key and `--force`.
   The command creates catalog objects only; it never charges/migrates customers.
4. Verify two new base Prices (USD 29/month, 290/year), two location Prices
   (USD 19/month, 190/year) and two staff Prices. Staff uses `billing_scheme=tiered`,
   `tiers_mode=graduated`, licensed recurring quantities and tax exclusive.
   Cumulative **additional-staff** tiers are 4/9/infinity, with 900/600/400 cents
   monthly and 9000/6000/4000 cents annually. Do not use volume pricing. Stripe
   Dashboard manual creation must use those exact fields; then configure all six
   new IDs and run `--apply` for expanded-tier verification.
5. Run sandbox checkout, fixed-date proration across 5/6 and 10/11 staff, annual
   renewal, failed-payment/pending update, cancellation, and signed-event replay.
   Verify invoice subtotals against the documented examples and tax separately.
   Confirm the existing webhook event set and scheduler/worker setup above.
6. Rebuild config/restart workers. New public prices become visible only after
   the immutable local mappings pass verification and publication gates. A source
   deploy alone intentionally leaves pricing unavailable when mappings are absent.

Existing-customer migration: owners retain old flat rates and monthly allowances.
In Plan, explicitly select “Review a switch to current pricing at renewal,”
review the server quote and confirm the dated change. Current resource-fit,
currency, outstanding-debt, discount, schedule, expiry and version checks still
apply. Migration creates the existing two-phase schedule with no proration today;
signed renewal evidence switches the snapshot/entitlements. If a provider call
is uncertain, reconcile the existing request before retrying. Never bulk-update
rate-card foreign keys or stored snapshots. Keep old Prices active while retained
customers use them. Reverting source does not reverse already-confirmed schedules;
resolve those through the reviewed support/provider recovery procedure.

This task verified mocked SDK contracts and isolated local UI fixtures. It did
not create real Stripe Prices, change a deployed catalog, charge a customer or
certify tax/live provider behavior. Complete the sandbox steps before production.

## Abandoned checkout and credential recovery (2026-10-15)

Deploy the source and rebuilt client/SSR assets together. This repair needs no
schema migration or Stripe price change. It does not migrate or replace paid
subscriptions. Retain all attempt/customer/subscription IDs and payment history.

1. Keep test/sandbox and live work on separate application databases. If keys
   were changed on a database with unfinished live checkout, restore the original
   Stripe account's live secret/publishable keys, subscription webhook signing
   secret and verified rate-card mappings together. Do not provision another
   account's prices over these records to clear an error. Check values privately;
   never copy credentials into logs, tickets or commands.
2. Rebuild cached configuration with `php artisan config:cache`, restart queue
   workers with `php artisan queue:restart`, and reload any persistent application
   server/SSR process through the deployment's normal process manager. Editing
   `.env` alone does not refresh cached configuration. For uncached local work,
   use `php artisan config:clear` instead. Verify scheduler/webhook health under
   the restored configuration.
3. In Subscription & billing → Plan, use Check billing status. Continue secure
   checkout verifies the stored original session before redirecting. To change
   quantities, edit the estimate and choose Start again. Stripe must confirm
   expiration of an open session before Review subscription becomes available.
   A completed payment updates the existing subscription instead.
4. An outage, missing object under another account/mode, or ambiguous creation
   remains pending with an actionable error. Restore the original environment
   and retry. Never delete local attempts, clear customer IDs or mark a request
   unpaid merely to unlock the UI: the original URL could still accept payment.
5. If a create response was lost, recovery reads the original customer and its
   sessions using the attempt metadata. An incomplete session list is not proof
   of absence. With no saved customer, only the original credential fingerprint
   and original idempotency keys within 23 hours can be replayed. Older or
   ambiguous cases require support to verify the original Stripe request/event
   history; do not manually reopen payment without proving the old session is
   no longer payable and checking for a completed subscription/invoice.
6. Manage billing uses the existing restricted portal configuration. It opens
   normally when that Stripe account/customer/configuration is available; an
   error is displayed within billing. Verify portal permissions/configuration in
   the same account, then retry. No paid customer is silently recreated.

Verify sandbox abandonment, restored configuration, expiration, continuation,
completion races, portal success/failure and duplicate webhook delivery before
release. Real live/test account certification and production MySQL concurrency
remain deployment checks. Local synthetic browser verification and mocked SDK
transport tests are recorded in the [recovery audit](../audits/2026-10-15-billing-recovery/README.md).

Provider contracts: [expire Checkout](https://docs.stripe.com/api/checkout/sessions/expire)
only closes open sessions; [Stripe API keys](https://docs.stripe.com/keys) isolate
live and sandbox objects. These constraints are why an API failure cannot safely
be treated as cancellation.

## Customer recovery refinement (2026-10-15)

The earlier recovery guard still blocked a stale test Checkout after returning to
live credentials; unprefixed numeric throttles also shared the same user counter.
Deploy the ADR-069 source and rebuilt assets together, rebuild cached routes and
configuration, and restart persistent processes/workers using the deployment's
normal procedure. This refinement needs no database migration or new Stripe Prices.

First inspect the affected business on the deployed server (read only):

```sh
php artisan billing:inspect-checkout BUSINESS_PUBLIC_ID
```

The report prints configured mode, saved checkout mode, status/reference,
configuration-cache state and whether the configured secret equals the private
`.env` secret. It never prints credentials, hashes, Stripe customer/session IDs or
customer contact details. `unknown` or null file comparison means a managed secret
source may be authoritative; it is not evidence that no secret exists.

- `checkout_mode=test`, `configured_mode=live`: an unconverted trial with no paid
  records can recover via Check billing status or Start again. The test attempt
  is retained as superseded, its former customer reference is stored privately,
  and the customer can review/confirm a fresh selection. No remote test session
  expiry is claimed. New Checkout uses a new live customer binding.
- `checkout_mode=live`, `configured_mode=test`: restore the **original** intended
  live account's deployment configuration. Customers cannot repair this. If the
  `.env` file is live but configured mode is test, investigate cache/process or
  managed-environment overrides. After verifying the intended source, rebuild
  with `php artisan config:cache`, refresh the deployment's route cache, restart
  workers (`php artisan queue:restart`) and persistent servers, then check/close
  the original Checkout. Never clear live attempt/customer IDs to unlock payment.
- Same-mode missing object: confirm the original Stripe account/sandbox and
  request history. A key prefix alone does not identify the account. Use original
  provider evidence before reopening a potentially payable purchase.
- Paid history, uncertain creation or another unresolved attempt: the safe guard
  remains. Use the original-account verification procedure above. No mass reset,
  credential guessing, silent paid migration or automatic duplicate payment.

Keep BRAND_SUPPORT_EMAIL pointed at the monitored support inbox. The default is
support@clipperdesk.com, consistent with the existing operator contact. Contact
support opens a draft with the safe checkout reference; it does not automatically
send mail or create a ticket. Operators correlate that reference with the
redacted recovery log and the retained business/change records. Inbox delivery
and response handling must be verified by operations, not inferred from the UI.

Capacity status (30/min), restart (5/min), review (10/min) and confirm (5/min)
have independent named limits. A 429 returns Retry-After plus customer-safe JSON.
The client checks once on entry, avoids repeat polling and displays a countdown
before enabling retry. These changes retain abuse protection. Repeated page
reloads are not an operator recovery procedure.

[Evidence and limitations](../audits/2026-10-15-customer-billing/README.md).

## Payment recovery follow-up (2026-10-25)

The inspector now accepts either identifier. A Support reference identifies the
exact checkout request, including historical requests; it is not a Business ID.

```sh
php artisan billing:inspect-checkout BUSINESS_PUBLIC_ID
php artisan billing:inspect-checkout CHECKOUT_SUPPORT_REFERENCE --provider
```

Default output is local-only. `--provider` performs GET requests for the saved
customer and all six current monthly/annual prices, reporting readable/matches
classifications without IDs, credentials, hashes, addresses or raw API messages.
The command never creates a customer, Checkout, subscription, payment or catalog
object. No session saved locally does **not** prove Stripe never received a request.

For this reported incident, supplied production output established test mode on
both sides, matching cached/environment secret and an unsaved session. It did not
identify the exact provider rejection or prove which test account owns the old
customer/catalog. Read-only `--provider` distinguishes unavailable customer,
missing ownership metadata and unavailable/mismatched catalog mappings.

After deploying code and built assets, rebuild the configured application/route
caches and restart the deployment's persistent workers. No new migration is needed
for this fix. On the affected unconverted trial, Start again can retire unfinished
**test** preparation while retaining evidence, unlock review and create a fresh
checkout only after owner confirmation. Do not directly reset production paid rows
or reuse this rule for live/unknown preparation. Paid subscriptions keep existing
immutable terms and capacity unless their owner confirms a change.

If current prices are absent/wrong for the intended account or mode, verify the
approved US catalog through the existing setup command before retrying a purchase:

```sh
php artisan billing:verify-capacity-rates US --apply
```

This reads configured/resolved prices and installs only verified local mappings.
For approved prices missing in the current **test** account, the existing
`billing:verify-capacity-rates US --provision` creates catalog objects only and
verifies both cadences. Review explicit CAPACITY_US component IDs first: configured
IDs belonging to another account must be corrected/cleared by the operator.
Live provisioning retains its existing explicit `--force` gate and launch review.
Never modify an old immutable rate card or migrate existing customers implicitly.

A declined first invoice stays retryable. A terminal unpaid initial subscription
releases only its active binding; paid invoices/confirmed attempts prevent release.
Status recovery for a paid change first reconciles then resumes the original
operation within 23 hours, with original keys, quantities, proration and period.
An existing pending payment links to Invoices. A repeated Stripe server error may
be cached for that key: do not evade it with a new key; inspect provider evidence.
After 23 hours or a changed period/account, reconcile through support before any
replacement operation. These bounds follow [Stripe idempotency](https://docs.stripe.com/api/idempotent_requests)
and [subscription lifecycle](https://docs.stripe.com/billing/subscriptions/overview).

Release verification must include actual sandbox monthly and annual Checkout,
card decline/retry, authentication, cancel/Back, successful return before webhook,
webhook replay/out-of-order, renewals and invoice/payment portal recovery in the
intended Stripe account. Local SDK fixtures do not certify the deployed provider.

### Fresh checkout still returns unavailable

If Start again completes but confirming the new selection returns unavailable,
treat this as a separate creation failure. Do not keep resetting attempts or
assume matching key prefixes validate customer/Price IDs. Run the enhanced
read-only inspector against the affected Business ID with `--provider`. Compare
both cadence mappings and customer readability in the intended Stripe account.
This command does not start a checkout or charge the customer.

After this diagnostic follow-up is deployed, the inspector's `checkout_failure`
also reports the last creation rejection's HTTP status, safe code and allowlisted
parameter, if available. It omits raw provider messages and secrets; old failures
have null because their exception was previously discarded. The server log for
“Stripe subscription operation failed” includes a private provider request
reference for inspection in Stripe's request logs. Successful original-attempt
retries clear the classification. Do not interpret 503 as proof of a temporary
outage: the application's safe wrapper also maps provider validation/configuration
errors to that customer response. Inspect the actual failure before changing
keys, tax settings, prices, existing subscriptions or customer bindings.

### Confirmed six missing prices in the test account (2026-10-25)

The affected owner's inspection returned a readable, undeleted, correctly owned
customer and six `resource_missing` / HTTP 404 price results. The current secret
matches the saved preparation and deployment configuration. The test catalog is
unavailable in that account; changing only API keys does not recreate its prices.
Stripe documents the [sandbox/live object separation](https://docs.stripe.com/keys#sandbox-versus-live-mode).

For this confirmed **test** setup, use the existing operator command (no --force):

```sh
php artisan billing:verify-capacity-rates US --provision
```

It creates/reuses the six approved recurring prices and installs verified local
mappings. It does not create a subscription, charge, customer, or change any paid
subscription. Once successful, run the read-only inspector again and confirm all
six price results are readable/matching. Then the owner must choose Start again,
review the saved selection and confirm. The old submitted quote still contains
old Price IDs and must not be silently rewritten.

If explicit environment overrides point to unavailable prices, correct them or
clear these six subscription-only variables to use command-managed mappings:

```dotenv
CAPACITY_US_MONTHLY_BASE_PRICE_ID=
CAPACITY_US_MONTHLY_LOCATION_PRICE_ID=
CAPACITY_US_MONTHLY_STAFF_PRICE_ID=
CAPACITY_US_ANNUAL_BASE_PRICE_ID=
CAPACITY_US_ANNUAL_LOCATION_PRICE_ID=
CAPACITY_US_ANNUAL_STAFF_PRICE_ID=
```

Rebuild cached configuration and restart persistent workers after an environment
edit, then rerun provisioning. Do not change the secret/webhook keys, tax policy,
SMS settings or paid records to work around missing prices. Live provisioning
keeps the separate explicit --force gate and release review.

The improved provisioner checks all explicit overrides before writing catalog
objects and names unavailable variables. The improved inspector reports whether
prices came from configuration or verified mappings, and recommends setup only
for confirmed missing/mismatched prices; a permission/outage/read failure calls
for provider access verification instead. New prices/cards preserve old history.

Incident verification: the owner supplied successful provisioning output and then
confirmed that Start again → fresh review → Continue opens the Stripe payment
page on the deployed site. This verifies the catalog/redirect recovery. Payment
completion, webhook receipt and activation require separate payment evidence.


## Automatic payment return — 2026-10-26 (ADR-072)

Deploy the matching application and client/SSR build together. This follow-up has
no migration, environment variable or Stripe Dashboard action. Keep the verified
monthly and annual catalog mappings; do not reprovision or reset subscriptions to
fix a return-screen issue. The workspace verifies the original session and updates
its result automatically, with bounded processing checks that stop on errors.

In the deployed sandbox, complete monthly and annual Checkout and confirm success,
updated quantities/header status and invoice history without clicking status.
Exercise both webhook-before-return and delayed confirmation, unpaid Back/cancel,
repeated visits, failed payment/retry and a temporary provider error. Do not use
success URL flags or subscription resets as payment evidence. Current local
results and remaining visual/deployed checks are in the
[return verification record](../audits/2026-10-26-payment-return/README.md).


## Paid subscription with stale checkout notice — 2026-10-28

Deploy matching application and client/SSR assets. There is no new migration,
environment variable or Stripe Dashboard action. An eligible already-confirmed
checkout is closed locally on the next billing visit, so the owner does not need
to pay, restart or click status again. Do not delete/reset attempts or paid data.
Strictly mismatched/unverified records remain protected and require the existing
read-only inspector/provider recovery rather than forced success. Confirm the
Plan, Overview and Invoices agree after rollout and validate monthly/annual
returns, repeated visits and a genuinely unpaid checkout. See the
[confirmed-state regression record](../audits/2026-10-28-confirmed-checkout/README.md).


## Fresh payment succeeds but Plan stays unconfirmed — JSON identity fix (2026-10-28)

This follow-up is backend-only. Deploy the application update through the normal
release process. No new frontend change, migration, environment variable, price
provisioning or Stripe Dashboard action is needed. Keep existing verified rate
cards and prices. Do not repurchase, delete attempts or reset paid subscriptions.

The fix preserves the saved verified rate identity across MySQL JSON key ordering.
Fresh successful payments complete the original request, and eligible previously
paid requests close automatically on the next authorized billing visit. Verify a
fresh monthly and annual sandbox account and confirm Overview, Invoices and Plan
agree without status clicks. Record actual deployed results separately from local
regressions; see the [root-cause evidence](../audits/2026-10-28-billing-json-identity/README.md).

## Two-month account trial rollout — 2026-11-29

FR-01: account trials are local BusinessSubscription dates set after verified
registration using `billing.trial_months=2`. They are not Stripe subscription
trials. Current paid Checkout supplies metadata only in `subscription_data`,
with no `trial_end` or `trial_period_days`. Do not add a second 60-day Stripe
trial, edit recurring prices, or shorten existing Stripe subscriptions to
implement this change. Legacy Cashier routes are disabled.

Deploy PHP/config and rebuilt client/SSR assets together, refresh cached config
and restart existing long-running app/queue/SSR processes through the normal
deployment workflow. No database migration or existing-date rewrite is needed.
Verify the public header, pricing FAQ, solution label and legal rendered copy
on the deployed host. Product Hunt descriptions require a separate confirmed
public edit. Any old promotional artwork/video text needs asset-specific review;
source text replacement does not change text burned into media.
