# AppSumo Solo Lifetime launch

**Draft for owner and AppSumo review, 2026-12-10.** No listing has been submitted.
The reported real-customer count is zero. The December release check confirmed
demo request delivery. It left production owner signup and verification pending.
AppSumo requires a live product with real customers and organic traffic and may
decline software it considers too narrow. See the [listing policy], [project
status](../project-status.md) and [open commercial decision](../decisions.md#2026-12-10-appsumo-channel-fit-and-solo-lifetime-offer).

## Listing draft

| Field | Proposed copy |
| --- | --- |
| Product | ClipperDesk |
| Category | Operations → Calendar & Scheduling |
| Tagline | Online booking, walk-ins, and client notes in one place |
| Description | Give clients a link to book with you. See appointments and walk-ins together, fit someone in when you have an opening, and pull up a returning client’s notes before their visit. ClipperDesk Solo Lifetime is for independent barbers, stylists, and other appointment businesses working from one location with one bookable professional. |
| Offer | Solo Lifetime. US$49 one time, pending agreement. One code, one business, one active location and one bookable professional. Codes cannot be stacked. |
| Included | Shareable booking page, appointment calendar, walk-in queue, client profiles and visit history, an owner download of core records, and up to 1,000 routine client emails per calendar month, subject to final deal terms. |
| Excluded | SMS and text top-ups, bulk marketing, online deposits, inventory, advanced reports, custom branding, and priority support. |
| Optional upgrade | Need more staff or locations? Review a separate ClipperDesk subscription inside the same workspace. Your valid Solo license stays attached to the business if that subscription ends. |
| Redemption | Open your AppSumo purchase, copy your code, and visit `https://clipperdesk.com/redeem/appsumo`. Create an account and verify your email, or sign in to select a workspace you own. No card or phone number is required to redeem. |
| Help | Use [ClipperDesk contact](https://clipperdesk.com/contact) for setup and account help. Use your AppSumo purchase for AppSumo billing and refunds. Share your ClipperDesk reference with support. Keep your purchase code private. |

Use three feature stories with real screens and fictional client data. Export
16:9 hero and gallery images at 1920×1080 where possible, at least 960×540 and
under 5 MB each. Check the final exports against the [AppSumo media brief].

| Story | Source to capture or crop | Alt text |
| --- | --- | --- |
| Give clients a link to book | Open the dedicated sample shop's public booking page from the [fictional demo](../demo-account.md). Use the booking flow in the [product walkthrough](https://clipperdesk.com/features/product-walkthrough) as the reference. | Public appointment booking page |
| Fit a walk-in around appointments | Use the [calendar](../../public/images/help/calendar.webp) for the hero and the [walk-in queue](../../public/images/help/walk-in-queue.webp) for the gallery. | Appointment calendar with walk-ins / Walk-in queue |
| Remember returning clients | Use the [client profile](../../public/images/help/client-profile.webp) and the workflow on the [client management page](https://clipperdesk.com/features/client-management). | Returning client visit history |

The [barbershop walkthrough](https://clipperdesk.com/solutions/barbershops) and
[salon walkthrough](https://clipperdesk.com/solutions/salons) supply real product
footage. Capture any missing frames in an isolated Solo demo with the agreed
limits. Prepare a separate reviewer login and a working fictional sample booking
link. Provide the reviewer credentials to AppSumo through its private fields.
Keep passwords, codes, verified URLs, and known real account details out of public
copy and repo history. The listing is for the shop workspace and booking software.
Show only the business types, languages, and regions we can support today.

**Buyer questions.** The email allowance resets on the first of each month at
00:00 UTC. Verification and password reset messages are separate. When the
allowance is reached, new bookings can still be recorded and the owner can see
which client messages did not send. A refund removes Solo access. A separate paid
subscription continues under its own terms. A business that returns to Solo with
extra active locations or staff must review them to resume new bookings.

**Records download.** From Billing, a verified workspace owner can download one
JSON file covering business identity, locations, service names and durations,
client names and contact information, notes they are authorized to view, and
appointments with service names, status and times. The refund export window is
measured from the recorded revocation time. The file does not contain sales or
payments, account credentials, form answers, attachments, messages, or internal
appointment notes. Keep it private and use ClipperDesk support for other records.

## Release sequence

1. **Prove use.** Finish the owner-authorized live signup and email checks and
   the first booking publication/send. Recruit in Ontario, British Columbia,
   and Alberta through warm introductions and the two-month, no-card trial.
   Extend the [Hamilton script and demo](../sales/hamilton-first-customers.md)
   to the other provinces. Target three shops taking actual appointments in at
   least two provinces. Look for two still using the product in week two.
   Track organic clicks, funnel outcomes, email volume and support time privately.
   Confirm the French customer journey and applicable requirements before
   actively recruiting in Québec. Keep USD prices explicit.
2. **Agree the deal.** Confirm category eligibility, equivalent plan and future
   updates, allowed regions, codes, optional upgrades, refund/deactivation,
   support coverage and a written maximum of 50 codes or fewer. Confirm revenue
   share, effective price, deductions, and Ramp payout ownership. Budget using
   the seller FAQ's starting 25% marketplace share and zero upgrades. At US$49
   that is US$12.25 before discounts and service costs, or about US$11.03 with
   the standard Plus discount. The normal listing minimum is 120 days. Confirm
   what happens if inventory sells out inside that window. Keep the paid launch,
   tax, privacy, regional and Stripe refund gates in the [decision
   log](../decisions.md#open-decisions) in force. [Seller FAQ] · [Listing policy]
   · [Payment policy] · [Partner terms]
3. **Rehearse locally and release with redemption off.** Use an isolated MySQL
   database for the rehearsal. Enable `/redeem/appsumo` only in that instance.
   Run the PHP suites and frontend build, then
   exercise the signed email link and activation through onboarding, public
   booking and actual email delivery on desktop and phone. Use fictional shops,
   separate test codes, and Stripe test mode. Rehearse a new owner, an existing
   owner, invalid and refunded codes, two simultaneous claims, lost responses,
   email outage and retry, quota/reset, SMS suppression, refund before and after
   redemption, exports, paid upgrade, failed or returned checkout, Stripe
   cancellation and resubscription, and the ordinary trial and booking journeys.
   The local [MySQL rehearsal](../../scripts/verify-appsumo-mysql.php) passed on
   native MySQL 8.0.42 with a disposable schema. It covered simultaneous code
   claims, crossing redemption and refund, duplicate refunds, the final email
   allowance, the code cap, repair of an interrupted migration with usage
   preserved, and access to Billing after a separate connection refilled the
   role cache before signup committed. Run `php scripts/verify-appsumo-mysql.php`
   with a local account allowed to create its own schema. [Operations tests](../../tests/Feature/Billing/AppSumoOperationsTest.php)

   Verify production has `APPSUMO_REDEMPTION_ENABLED=false`. Check current
   database backup and rollback readiness, then apply the additive migrations
   before the updated app and workers serve traffic. Ordinary signup, booking
   and billing use the new schema even with redemption off. Verify the active
   revision, migration status, normal signup and booking pages, and the 404
   response from the redemption URL. Keep test codes and Stripe Sandbox on the
   local instance. If this disabled release must be reverted, restore the
   prior code and matching assets while keeping the additive schema.
4. **Submit the listing.** Once pilot evidence, paid-market sign-off and the draft
   deal are ready, complete [the Partner Portal] draft with assets, the tested
   review login and sample booking link. Check the exact CSV/refund report format
   with AppSumo. Issue approved live inventory only in the intended database and
   only after verifying all three loaded settings below. Supply the private CSV
   and redemption URL. Proceed through the portal's review, any requested
   revisions and its test stage. Set a launch date only when the signed deal,
   production redemption and support are ready. [Submission guide] · [Review stages]
5. **Operate.** Assign a named person and backup for buyer questions, support and
   refunds. Reconcile confirmed refunds at least weekly and check daily during
   launch. AppSumo requires redemption for at least 60 days from purchase and
   keeping redemption available for at least three months after delisting. Its
   general support terms require a response within four days and resolution
   within 14. Pause new sales through the partner portal if needed. Preserve
   previously purchased access, ongoing support and outstanding redemptions.
   Monitor paid sales, redemptions, real first bookings, shops active at 30 days,
   refund rate and support minutes. [Partner terms] · [Redemption instructions]

## Operator commands

The default `.env` values are `APPSUMO_REDEMPTION_ENABLED=false`,
`APPSUMO_MAX_ISSUED_CODES=50`, and `APPSUMO_MONTHLY_CLIENT_EMAILS=1000`.
Set the approved cap and email allowance before issuing. The cap counts every
issued code, including refunded ones. The email allowance is fixed per code at
issuance. Refresh cached configuration after approved environment changes and
verify the route and loaded values in the intended deployment.

Use a restricted deployment shell and the email of the verified platform billing
administrator operating it. In production, add `--force` only for approved writes.

```sh
php artisan billing:appsumo-issue 50 solo-launch.csv --operator=ADMIN_EMAIL
php artisan billing:appsumo-refunds PRIVATE_REFUND_CSV --column=Code --reference=REPORT_REF --operator=ADMIN_EMAIL
php artisan billing:appsumo-refunds PRIVATE_REFUND_CSV --column=Code --reference=REPORT_REF --operator=ADMIN_EMAIL --apply
php artisan billing:appsumo-inspect LICENSE_REF --operator=ADMIN_EMAIL
```

Replace the count with the agreed batch size. The issuance command writes a new
private one-column CSV with no header under `storage/app/private/appsumo/`. Upload
the file only after the command succeeds. Restrict access to the file and remove
local export copies after verified upload. Keep test codes in the isolated
local database. Never upload them as sale inventory.

Download the refunded-codes report from **Sales & Analytics** in the Partner
Portal. Preview first. Supply the actual header via `--column` and a report date
or safe report reference. Apply the same reviewed file with `--apply --force` in
production. Invalid or unknown codes stop the batch. Correct the source in the
portal before retrying. Repeated imports preserve the first revocation. A refund
does not cancel a Stripe subscription or delete business records. Inspect the
license by its safe reference. For a code AppSumo confirms was wrongly marked as
refunded, escalate to Billing and AppSumo for a reviewed recovery. Preserve the
original refund evidence. [Redemption instructions]

[AppSumo media brief]: https://partners.appsumo.com/docs/listing-brief.md
[Listing policy]: https://appsumo.com/partner-terms/listing-policy/
[Seller FAQ]: https://sell.appsumo.com/p/faq
[Partner terms]: https://appsumo.com/partner-terms/
[Payment policy]: https://appsumo.com/partner-terms/payment-policy/
[Redemption instructions]: https://help.appsumo.com/article/93-how-do-i-set-up-my-redemption-flow
[Submission guide]: https://help.appsumo.com/article/92-how-do-i-submit-my-product
[Review stages]: https://help.appsumo.com/article/701-how-we-vet-new-new-listing-applications
[The Partner Portal]: https://partners.appsumo.com/self-submission
