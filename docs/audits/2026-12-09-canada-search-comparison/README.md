# Canadian search competitors and existing-page changes — 9 December 2026

## Search evidence and its limits

The owner explicitly requested comparison with actual leading Canadian search
results and implementation on existing pages, prioritizing barbershops, salons
and real signups. Three buyer queries were sampled in Chrome's Google Web
results with `gl=ca`, `hl=en`, `pws=0` and ten requested results. Google displayed
Canada and **Results are not personalized** in its footer. It also retained an
India device location. This is therefore a **Canada-targeted sample**, not a
Canadian-IP/Hamilton-local rank check or a claim that every Canadian sees this
order. The browser was signed in; non-personalized does not mean anonymous.

Count only ordinary organic web results. Exclude sponsored results, AI Overview
citations, People also ask and related-search links. Record the visible order,
not an invented national ranking or market share. [Captured URLs and complete
first-page orders](results.json) preserve this distinction without account data,
tracking parameters or exact device location.

| Query | Organic 1 | 2 | 3 | 4 | 5 |
| --- | --- | --- | --- | --- | --- |
| barbershop software Canada | WeiBook | Capterra | Square | SQUIRE | Zivly comparison article |
| salon booking software Canada | Square | Capterra | salonMonster | Phorest | Zolmi comparison article |
| salon client management software Canada | Capterra | Square | Phorest | salonMonster | Zolmi comparison article |

There is no single universal top five across these searches. The **five core
vendor benchmarks** are all distinct vendors whose own product/company landing
page appeared in the first five ordinary results of at least one query:
Square, WeiBook, SQUIRE, salonMonster and Phorest. Capterra is an important search
competitor but is a directory. Zivly and Zolmi occupy real top-five positions
with vendor-authored comparison articles; they are not independent endorsements.
Their positions remain in the matrix rather than being silently removed.

ClipperDesk was absent from the observed first pages. That establishes this
sample only; the [authenticated GSC audit](../2026-12-09-acquisition-recovery/README.md)
is the source for historical impressions, country/query averages and clicks.

## Five primary landing-page benchmarks

Each page below was read through primary-source web content and opened live in
Chrome on 9 December. Public CTA destinations were inspected without submitting
forms or creating accounts. These observations assess presentation and stated
offers; they do not independently verify customer counts, feature performance,
Canadian regulatory suitability or each vendor's completed signup experience.

| Benchmark and observed positions | What a buyer can assess on the page | Relevant ClipperDesk change |
| --- | --- | --- |
| [Square barbershops](https://squareup.com/ca/en/solutions/barbershop), [salons](https://squareup.com/ca/en/solutions/beauty): barber #3, salon booking #1, client management #2 | Separate industry framing; product visuals; named shop-owner evidence; setup/migration help; self-service and sales paths; Canadian destination URLs. It also advertises integrated payment and business tools. | Show our actual relevant product screen early, explain setup, and provide both trial and live-demo paths. Retain our different payment boundaries. |
| [WeiBook barbershops](https://weibook.co/en-ca/barbershop): barber #1 | Explicit Canadian barbershop introduction, illustrated workflow panels, free-signup/demo choices, pricing link and switching questions. Its advertised automation/commissions/payment capabilities exceed our page's supported scope. | State the booking/walk-in problem clearly, show the real calendar, and let the buyer rehearse a specific shop workflow. Do not copy its AI, payout or migration guarantees. |
| [SQUIRE](https://getsquire.com/): barber #4 | Barber-only positioning, visible product UI, vendor-reported usage figures and shop stories; clear get-started, pricing and demo destinations. Broad tools include payments and automated retention. | Narrow the acquisition pitch to the actual barber day. Substitute honest fictional product evidence and a concrete trial exercise for unavailable customer proof. |
| [salonMonster Canada](https://salonmonster.com/canadian-salon-software/): salon booking #3, client management #4 | CAD pricing, stated no-card trial, visible device/product examples, customer references, switching support and a short start/switch/use sequence. It advertises integrated payments and other tools. | Make our USD currency and included staff/location explicit. Explain the no-card trial and first setup steps; bring a client-record screen into view. No CAD, free-migration or hosting claims copied. |
| [Phorest Canada](https://www.phorest.com/ca/): salon booking #4, client management #3 | Defined premium-salon audience, software visuals, vendor-reported social proof, demo/quote choices, local contact information and switching/onboarding answers. | Keep an accessible human demonstration path and answer switching questions early. No invented office, customer count, certification or quote-based enterprise capability. |

## What this explains — and what it does not

The comparison identifies specific buyer-facing gaps: our relevant real screen
was hidden in a lower-page disclosure; the industry hero's alternative action
was an illustrative exercise; pricing currency/inclusions required a separate
page; and setup steps were less visible than broad feature coverage. Those are
reasonable conversion improvements. They are **not proven explanations for
Google's ranking order** or evidence that any single change will reach top five.

There is also a real product-fit difference. Several ranking vendors advertise
integrated payments, deposits, automated marketing and other capabilities we
cannot promise. A buyer requiring them may not be a suitable ClipperDesk trial.
Our current initial audience should have a supported scheduling/client-record
problem and be willing to retain their existing payment arrangements. Existing
limits remain visible. Future capability work requires its own scope decision.

We have no verified customer case studies to put beside competitors' customer
stories. Do not create testimonials or treat fictional screenshots as customers.
Earn evidence through actual owner trials, permissioned feedback and observed
activation. Similarly, source mentions/links are a continuing distribution task;
copy changes cannot create third-party recognition by themselves. No backlink
profile, keyword volume or competitor conversion rate was measured here.

## Changes implemented on existing pages

### Homepage and the two industry pages

- Homepage title, description and opening audience now prioritize salon and
  barbershop booking. Brand headline, supported industry destinations and product
  scope remain. No city clones, new articles or indexable routes were added.
- Barbershop/salon headlines identify the actual booking and client-record task.
  Meta descriptions explain the workflow and USD price review. Stable canonical
  URLs, video-first presentation, videos' publication dates and existing sample
  exercises remain.
- Both industry pages now show the actual calendar/client profile, captioned as
  fictional demo data, immediately after the hero. Enlarge remains keyboard
  accessible. The explanatory exercise follows this real-product evidence.
- A shared Start with one service panel explains email verification, one service
  setup, a fictional workflow rehearsal and the owner's review before going live.
  Creating a trial does not import records or publish automatically.
- Both hero and evidence panels offer the existing PublicCta plus a live-demo
  link to `/book-demo#demo-result`. The latter reaches the existing request form;
  it does not reserve a time or bypass email-code verification.
- Canadian buying FAQs explain USD subscription pricing, locations/bookable
  staff, reception/admin inclusion, no-card/no-automatic-charge terms and
  switching review. No fake local office, CAD billing or country hosting promise.

### Verified price and signup handoff

The starting monthly price comes from `PublicPricingCatalog::present()`, the
same verified and currently active rate projection as Pricing. The two focused
pages receive only currency, base amount and included location/staff counts.
Provider identifiers and rate fingerprints are not exposed. Currently the
verified standard base displays US$29/month before tax for one location/one
bookable staff member, with additional costs explained and a full-price link.
No competitor price advantage or currency conversion is claimed.

When no verified monthly price is available, the amount disappears and the
price-review, trial and demo paths remain. There is no hardcoded fallback price,
new discount, payment authorization, rate change or entitlement grant. This
summary describes the standard monthly base, not an individual future quote.

Registration now names the outcome and next step: create the account, verify
email, then begin the shared two-month trial. Email address replaces Work email;
a corporate-domain address is not required. Field requirements, Google account
completion, terms, password confirmation, saved pricing intent and backend
provisioning remain intact. The existing Google failure message uses AppNotice
instead of a separate custom error block. No Google signup-identity tracking or
new analytics event is introduced; existing bounded solution CTA contexts apply.

Vue, SSR and the readable non-SSR fallback include the key evidence and links.
The fallback avoids repeating the first screenshot and retains one H1.

## Verification and release state

Local checks completed:

- Full Marketing, Registration and GoogleAuthentication run: 387 passed,
  four skipped, 6,340 assertions. Three skips are opt-in built-SSR checks and
  one is the alternate disabled-registration feature branch.
- Focused price safeguards use real test rate cards: current base/inclusions,
  inactive-price removal, no private pricing fields and unaffected other
  industries. The homepage test now checks the approved focused title.
- Frontend/SEO-script checks: 51 passed. Client/SSR builds, PHP style and all
  28 frontsite budgets passed. Built-SSR checks are recorded separately below.
- Browser screenshots reviewed for desktop product evidence and signup, and
  360px/433px phone views. No horizontal overflow on the changed public pages or
  registration; primary/secondary trial-panel actions measured approximately
  48px high. Native phone trial clicks reached registration. Demo links settled
  with the form visible (top approximately 208px), not only the correct URL.
- An isolated second local preview disabled pricing through a process environment
  variable, without changing `.env` or saved rates. Its panel omitted the price
  and its trial still reached registration.
- The real expired-state Google callback returned registration with one concise
  AppNotice on desktop and phone. Email signup stayed available; an empty submit
  kept the page and focused the required business name. No terms were accepted,
  credentials created, real account/demo request submitted or outbound mail sent.

The first built-SSR run was sandboxed and could not reach the local renderer,
so its three renderer-dependent checks fell back and failed. The retry with
local-service access passed **35 tests / 947 assertions**, including all three
renderer-dependent checks. This focused run overlaps the full suite; do not add
the two test counts as if they were distinct tests.

**Not deployed.** No live ranking, click, signup, activation or revenue improvement
is established. These edits are ready for review/release after the recorded
checks. Production verification still requires an actual phone, guest opt-in
CTA receipt/private-page exclusion, real authorized verification/demo-code
delivery and trusted first-party signup/activation counts. Existing Forge/SSH
access limitations were not bypassed. The earlier SaaSworthy correction remains
pending vendor sign-in and was set aside for this requested comparison.

## Follow-through aimed at real customers

Release this bounded change, then use the [Hamilton sprint](../../sales/hamilton-first-customers.md)
to put relevant owners through a real demo and assisted first setup. No messages
were sent on the owner's behalf. The existing working targets remain five demos,
three verified trials and two published setups over the sprint, not forecasts.

Read GSC by the same query/page/country/device in complete matched windows;
measure Canadian clicks and relevant query movement separately from site-wide
average position. Avoid daily title churn. Use trusted first-party counts and
owner-confirmed trial cohorts to assess actual activation, excluding known tests.
Keep GA's opt-in sample and private-account exclusions explicit. A CTA event is
not a signup. If relevant demos do not become trials, address the observed
fit/trust/setup objection before adding more pages or spending on traffic.
