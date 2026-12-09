# Public pricing

### Focused industry starting-price projection — 2026-12-09

The existing barbershop/salon pages may show the default market's verified
monthly base and included location/staff counts from PublicPricingCatalog.
Currency is explicit, before-tax and additional-cost limits remain visible,
and the full calculator is linked. Expose no provider identifiers, fingerprints
or new purchasing semantics. Inactive/unverified/missing monthly rates hide the
amount while preserving trial/demo paths. This does not add CAD prices, change
promotions or guarantee an individual future quote. Verified with the real test
catalogue, price deactivation and a pricing-disabled local browser preview.

## Two-month standard account trial — 2026-11-29

Owner-approved FR-01 change supersedes the three-month standard trial approved
on 2026-11-07. New verified accounts receive **two calendar months**, with
month-end clamping and no automatic charge or card requirement. Existing saved
trial dates, separately agreed pilot dates and paid subscriptions remain intact.
`billing.trial_months` controls onboarding; the public header/pricing badge reads
the same shared configuration. `billing.trial_label` is `2-month`; retained
`trial_days=60` is compatibility data, not the calendar expiry calculation.
Legal templates and solution copy use the shared label. Stripe Checkout starts
an explicitly confirmed paid subscription and must not append another provider
trial. Retired Larafast/Cashier routes remain disabled. Product Hunt launch and
product descriptions must match the two-month offer; its separate public-edit
confirmation is required by the connector. Historic audits retain their original
observations. Deployment and external saves require separate verified evidence.


Updated: 2026-10-12. Requirements: [FR-01](../product-requirements.md#fr-01-saas-registration-and-subscription-management), FR-13, [PRD §9](../product-requirements.md#9-subscription-packaging-and-commercial-rules); ADR-054/056/057/061/063.

The `/pricing` acquisition page offers the same single location/bookable-staff
subscription as [Subscription & billing](subscription-billing.md). It does not
fall back to Starter/Pro when capacity billing is unavailable. Publish only
approved, enabled, remotely verified immutable rates with a current active base
price. Ordinary pricing visits perform local reads, without calling Stripe.

`PublicPricingCatalog` exposes only currency, cadence, component amounts and
monthly text allowance; provider IDs, fingerprints, rate-card IDs and credentials
are excluded. Both public and owner calculators use `capacityEstimate` and
`capacityAnnualSaving`. The server review and provider evidence remain the
financial authority. Public estimates never reserve capacity, create a payment,
change a trial, or grant an entitlement.

## Presentation

- Shared public SEO hero/breadcrumbs/typography with starting USD 29/month and
  a trial panel. Primary signup carries no quantities; trial is two calendar months, starts after verification, requires no card and never charges
  automatically. Publish prices only when current mappings are verified.
- Six concise, implemented capability groups precede transparent base/location
  rates and a progressive staff-band disclosure. No artificial feature tiers,
  unlimited messaging or unimplemented enterprise capabilities.
- Optional native estimator disclosure below growth pricing. Default one
  location/person/monthly, five example presets, reset, labelled whole-number
  controls, disabled boundary buttons, live integer-cent breakdown and validation.
- Yearly estimate shows the full amount charged upfront, rounded monthly
  equivalent and exact savings. Ten monthly amounts purchase a full year.
- Staff bands apply across the entire business. Non-bookable users do not count.
  Inputs/presets never reserve resources, change a subscription or authorize payment.
- Text allowance resets monthly and is pooled; segments and supported US/Canada
  destinations affect use. Current capacity allowance is 100 per bookable staff,
  including 2,000 for 20 staff; retained allowances remain unchanged.
- USD, taxes and separate client payment fees are explained at the calculator and
  in focused commercial questions. Incomplete Stripe setup retains a trial path.

## Signup handoff

Optional estimator CTA passes `plan=capacity`, cadence and bounded location/staff counts.
Email and Google signup validate current public availability and persist those
preferences in `OwnerRegistrationIntent`. Google uses its server-saved OAuth
selection rather than replacement submitted fields. Plain signup remains valid
without a pricing preference. Old Starter/Pro and malformed selections are rejected.

The verified owner's own business retrieves its saved preference. Initial owner
calculator defaults to at least the saved counts and actual resource usage, only
when no provider subscription exists. Purchased/pending quantities remain authoritative
and do not use these preferences. Owners must still review current prices and
confirm a separate secure checkout. Signup does not create branches or people.

Deploy the additive `2026_10_12_000001_save_capacity_signup_preferences` migration
before activating the new signup code. Existing columns and historical selections
are not rewritten. The progressive revision requires new verified Stripe Price mappings; follow
[the upgrade guide](../deployment/subscription-billing-stripe.md#progressive-pricing-upgrade-2026-10-12).

Search metadata and starting-price offer specifications describe the same published
base/cadence, with explicit additional progressive charge descriptions. No hidden legacy offers, invented reviews or fixed total for arbitrary
capacity appears in structured data. Schema markup is not a rich-result guarantee.

Evidence: `PricingTest`, billing/auth/marketing regressions, frontend helper tests,
client/SSR builds, public asset budgets and the
[dated review](../audits/2026-10-12-public-pricing/README.md).


Current verification: [progressive-pricing audit](../audits/2026-10-12-progressive-pricing/README.md).
Earlier calculator-led evidence above is historical and superseded by ADR-063.

## 2026-10-13 content and SEO review

Pricing copy now distinguishes the paid software subscription from received
client-payment recording and unavailable online deposit collection. Notification
copy requires enabled delivery providers, consent and available SMS credits. An
unavailable catalog does not imply a zero published allowance or invent a sales
contact. Yearly-only rates select a usable yearly estimate, including on reset.
Server metadata and current offers update through the shared SSR/client head;
primary production canonicals use the configured brand host. Commercial rates
and billing rules are unchanged by this editorial review. See the
[public website contract](public-website.md) and
[dated evidence](../audits/2026-10-13-public-content/README.md).

## First-payment offers (2026-11-01, ADR-078)

Public pricing publishes only the active best automatic seasonal offer, alongside
verified base rates. Hero and estimator place the compact gift/percentage campaign strip inside the
price card and lead with the discounted first month/year amount. A single line
states the regular renewal and before-tax qualifier; omit the expiry-time and
coupon-instruction paragraphs. A welcome-saving row completes the breakdown.
Keep 18px between Estimated subscription and the offer strip. Private codes are never published by the
catalog. Code entry happens in the authenticated Plan review. Signup preferences
remain preferences, not a reserved discount or payment authorization. Current
eligibility is checked at review and again at confirmation.

### Separate yearly and promotional savings (2026-11-01)

Yearly summaries show 12 monthly payments, the yearly saving, the regular yearly
subscription, then any named first-payment promotion separately. Total first-year
savings compare the actual first payment with 12 monthly payments; never add the
percentages. Without a promotion, show only the recurring yearly saving. Existing
retained-rate comparison guards remain. Pricing page signed-in owner actions,
including header/mobile CTA, open an authorized workspace's subscription Plan tab
with Manage subscription wording. Accounts without billing authority retain the
existing workspace fallback; no authorization is bypassed.

## Acquisition clarity — 2026-11-05

Added answers about shared pricing across supported business types and potential
subscription tax, optional extra text credits and separate external payment fees.
Feature copy distinguishes recorded payments and enabled/consented messaging.
A product-walkthrough/industry handoff lets visitors check fit before subscribing.
Rates, calculations, offers, signup intent and financial actions are unchanged.


## Three-month account trial — 2026-11-07

Owner-approved FR-01 change: newly verified accounts receive three calendar months,
clamping month-end dates without overflow. Existing saved trial dates and paid
subscriptions are unchanged. Public pricing uses “Three months to make it yours”
and “3-month free trial”, without launch/urgency claims. No card is required;
a paid subscription requires separate confirmation. Actual saved end dates remain
authoritative in the subscription workspace.

Pricing trial CTA refinement: “Start your free trial” carries a compact, static
lightning badge reading “3 months free” at the top right. The contrasting lime
badge has no animation or urgency claim. Visual verification remains pending.

Trial badge palette refinement: pricing and signed-out desktop/mobile header
trial actions use pale indigo, navy text and a gold lightning icon. Authenticated
subscription/dashboard actions omit the badge. Supersedes the lime palette above.
