# Product experience and presentation

Scope: presentation of existing Phase 1 capabilities, under FR-01–FR-20 and
PRD sections 3, 4, 10 and 12. This document does not promote deferred features,
change domain rules, or waive release gates. See [design-system](../design-system.md),
[decisions](../decisions.md) and [requirements](../product-requirements.md).

## Shared contract

- An appointment is the scheduled visit. Booking is the process or public page
  used to reserve it. Staff actions use “Add appointment”; client journeys use
  “Book an appointment”. Existing stored values and user-entered data are retained.
- Daily operations use 14px body text, 12–14px metadata, 17px section headings,
  24–28px page headings (26px in the workspace), 40px desktop controls and at least 44px touch controls.
  Public/auth inputs remain 16px to avoid mobile focus zoom. Root rem sizing
  remains unchanged. Spacing and semantic tokens live in the shared styles.
- Pages have one primary heading, nearby actions, and proportional empty states.
  Required fields have visible labels; field errors are associated with controls.
  Native modal dialogs contain focus, support Escape, and restore the trigger.
- Preserve payment collection versus recording, provider acceptance versus
  delivery, simulation versus live sending, and prepared versus published setup.
  Do not conceal policy, consent, expiry, access or destructive consequences.
- Audit presentation is a read-only whitelist of meaningful changes. Stored
  append-only evidence is never rewritten. Plan names come from the shared
  catalogue; private payload fields are not rendered as change summaries.
- Views named Appointment list, By staff, and Now & next represent the same
  permission-filtered schedule. Internal saved preference keys remain compatible.

## Customer-first notifications and recovery

Every prompt follows the [shared notification and recovery contract](../design-system.md#customer-first-recovery-and-notification-composition-2026-10-15)
and the persistent [agent rules](../../AGENTS.md). `AppNotice` provides neutral,
icon-led inline feedback with a concise heading/body and spaced action slot.
Workspace notices, shared Feedback alerts and ToastRegion use it. Related
recovery states belong in one notice, controls wrap with 10px gaps and 14px
separation from text, and customers never receive server configuration tasks.
Persistent errors stop retries; waits are explained and support is reachable.
Existing bespoke module notices adopt the standard when touched, without claiming
an unverified product-wide replacement. FR-01–20 scope and financial rules remain.

## Review and evidence

The article editor uses a single Status control, Draft or Published, within
Article. The owner's 2026-11-04 refinement removes the separate Publication
section and manual reviewer/date fields. Saving Published records the current
named administrator and UTC time automatically; routine edits retain the first
publication date. Material content, image and search changes refresh the review
and updated date. Draft remains private regardless of Active. The article list
labels its read-only timestamp Published at (UTC). Authors can save text
before adding a featured image. A failed featured-image upload keeps the text
and offers saving the draft or choosing a valid replacement; never show raw
`data.thumbnail.<id>` paths as recovery copy. Image guidance names JPEG/PNG/WebP
and the 5 MB limit. A successful retry clears the old image error while preserving
unrelated field feedback. Required image, summary, topic and search fields are
checked on publication; removing manual date entry does not bypass those gates.
Filament's native field-validation and brief save confirmations remain attached
to the actual form controls; no extra stacked page notice is introduced.
Verification and production limits belong in the dated article-upload audit.

The 2026-10-29 owner refinement keeps optional gallery controls compact, opens
only one photo editor at a time and previews chosen images before saving.
Logo/cover/portrait changes retain clear saved/local state and draft recovery.
Public gallery/team/verified-visit review presentation and the completed-visit
feedback path follow ADR-074. See [presentation](booking-presentation.md),
[reviews](client-reviews.md) and the [dated evidence](../audits/2026-10-29-booking-presentation/README.md).

ADR-075 refines the same low-effort setup contract. **Photos & branding** is a
direct navigation destination and remains optional. Distinct photo loading,
empty and unavailable states avoid treating platform failure as owner error;
preserve previews/drafts and offer support instead of futile retries. Staff
profile status/branch edits require no typed reason while automatic change and
retained-appointment evidence remains. Approved signed-in billing estimates stay
readable during provider-mapping preparation; purchase authority remains verified.
Google search follows the explicit light surface, stops on authentication denial
and keeps typed addresses available for manual entry. See the
[setup recovery audit](../audits/2026-10-29-setup-recovery/README.md) for local
operational evidence and unresolved external configuration.

The platform inventory, visual coverage, role checks, tests and explicit gaps
are recorded in [the dated audit](../audits/2026-10-02-platform-refinement/README.md).
Source review and build success do not count as rendered-screen verification.
Legacy/quarantined routes follow their accepted access decisions, including the
administrator-only restoration in ADR-060. Missing domain module specifications
remain tracked in OPEN-14; this specification only covers presentation.

### Platform account bootstrap

Under FR-19/20 and ADR-059, internal staff sign in at `/admin/login`.
Valid administrator credentials lead into the panel's email-verification screen
when needed, then directly to `/admin`. Verified email, an active administrator
role and platform session limits are required for operational access. This panel
does not require authenticator enrollment or challenge a second factor.
`make:admin` links directly to this flow. The separate `/platform` support
workspace retains its existing MFA policy under ADR-013/023.
See the [administrator setup guide](../deployment/platform-admin.md) for routes,
security boundaries, session expiry and environment-specific account recovery.

Under ADR-060, verified active administrators see all retained Content, Users
and Payments menus. User creation/editing and platform-role grant/revocation are
reasoned and audited. Roles uses Business-owned custom-role services; Permissions
and legacy provider billing records are readable with historical-data protections.
The dashboard shows user/business/active Business subscription counts and user
growth. The separate `/platform` workspace retains its existing entry policy.

## StepES-inspired record composition

Use primary-blue navigation and the pale operational canvas, shared breadcrumbs,
labelled `SearchField`, record toolbar and native `DataTable` patterns. Keep
identity/contact metadata in the first column on mobile, hide secondary columns
at the same 768px breakpoint, preserve local table scrolling and keep amounts
and row actions unbroken. Prefer aligned records over individual record cards
when users compare clients, services, staff, events or sales. Reports disclose
secondary filters while retaining selected-filter counts. These presentation
patterns do not change permissions or domain calculations.

Fresh follow-up evidence and exclusions: [StepES-inspired refinement](../audits/2026-10-02-stepes-inspired-refinement/README.md).

Workspace surfaces distinguish canvas, navigation, toolbars, headings and record
bodies through shared tokens. Navy ink strengthens body, label and metadata
contrast; indigo identifies actions and navy identifies navigation. Desktop and mobile
navigation share these tokens. Latest limited visual verification:
[surface hierarchy](../audits/2026-10-02-surface-hierarchy/README.md).

The latest owner-selected shell uses primary-blue desktop/mobile navigation with
inverse brand/text and a visible selected/focus state. Signed-in headers use a
subtle blue wash, business identity and a defined account disclosure. Content
backgrounds and all existing actions remain as implemented.
[Latest shell evidence and gaps](../audits/2026-10-02-brand-account-menu/README.md).

The public frontend's brand-primary navy (`#172554`) also defines authenticated
navigation and header identity. The account popover uses compact labelled icon
rows, sentence-case grouping and wrapping identity details; billing links retain
their existing permission filter and workspace destinations. A single permitted
workspace has one Subscription & billing action. Multiple workspaces retain their
names under Business billing. No account or billing behavior changes.

## Daily workspace

The [dashboard contract](dashboard.md), ADR-043 and [dated evidence](../audits/2026-10-02-daily-workspace/README.md)
define the daily landing screen. Now & next is the default for new preferences.
Urgent operational exceptions and unpaid visits have direct authorized actions;
financial information follows the schedule. Phone/tablet layouts expose a compact
attention summary with disclosure, rather than stacking every desktop section
above the current customer. Personal and finance-only scopes are independent of
professional titles. The record drawer, calendar and checkout preserve context,
access rights and the existing authoritative mutation services.


## Calendar refinement (2026-10-03)

Calendar uses the same brand shell and native dialog/select system with a dedicated,
compact schedule composition. `AppointmentCard` and pure `calendarWorkspace`
helpers separate card hierarchy from UTC capacity subtraction and lane layout.
The local calendar stylesheet owns schedule geometry; unrelated pages retain their
existing density. Shared `AppSelect` accepts an optional empty-selection placeholder
while preserving its native option/value, search, keyboard and multiple-selection
contracts. Defaults on other pages remain compatible.

Evidence and design rationale: [Calendar audit](../audits/2026-10-03-calendar/README.md).

## Clients refinement (2026-10-03)

The [client-records specification](client-records.md), ADR-046 and
[dated review](../audits/2026-10-03-clients/README.md) define the operational CRM.
Directory rows show identity/contact, last/next visit, preferred staff and exact
completed-visit count. Search, relationship/staff filters and sorting run on the
server with pagination. The default profile prioritizes the next booking, visible
important notes, explicit preferences and recent past visits. Visits, payments,
notes and supporting records progressively disclose detail. Calendar rebooking
uses today's eligible catalogue and a review drawer; Queue handoff retains the
canonical Client. Financial totals come from completed/open sales per currency,
not appointment quotes. Existing authorization, consent, private files, privacy
cases and reviewed merge commands remain authoritative.

## Team and availability refinement (2026-10-03)

ADR-048 and the [workforce specification](team-availability.md) define a single
compact operational directory, weekly coverage, time off and manager Access.
Profiles use four contextual drawer sections; active reserved-time ratios, today's
shift, booking gaps and appointments lead into Calendar. Different weekday hours,
split shifts, copying and dated exceptions use precise branch-local time controls.
Impact review names affected appointments and preserves edits after recoverable
failures. Services use searchable category groups and explicit duration/price
overrides; custom access groups use business capability labels. Read-only staff
views and smaller screens retain the same authority with focused day lists.
The dated [Team audit](../audits/2026-10-03-team/README.md) records browser evidence
and limits. Screenshots do not establish independent accessibility certification.

## Services refinement (2026-10-04)

[ADR-049 and Services](services.md) define the compact category catalogue and
three-section drawer. Search/filter/sort, natural durations, inherited staff/branch
prices, setup warnings, parent add-ons and inline categories replace the generic
CRUD flow. Explicit save, pending-command replay, unsaved guards and review reasons
protect configuration changes. Phone rows retain useful price/time/availability
metadata; narrow summaries avoid broken currency values. The
[Services audit](../audits/2026-10-03-services/README.md) records local evidence and
remaining scope limits.

## Public privacy notice (2026-10-12)

Under FR-01, FR-05, FR-09–14 and FR-19/20, `/privacy-policy` uses the existing
public MarketingLayout/Header/Footer and a complete server-rendered HTML fallback
inside the Inertia root when the optional SSR service is unavailable. One policy
body drives initial HTML and interactive visits. The contents menu is a native,
compact disclosure above a centered reading column; it works without JavaScript.
Account sign-in and registration link the same public route. OAuth behavior is
unchanged; the notice describes only the installed openid/profile/email flow.

Owner-supplied operator/contact facts live in `config/privacy.php` and are reused
in Company, Security, Terms and Refund pages. No public review banner is shown
on the privacy page, at the owner's request. That does not close the internal
approval/operations checks. Effective date, indexing and sitemap eligibility
require complete, explicitly approved publication configuration. The scoped
privacy styles do not change the authenticated theme. Related Terms/refund remain
separate review documents. [Audit, blockers and resubmission checklist](../audits/2026-10-12-privacy-policy/README.md)
and ADR-062 record the contract and verification boundary.

### Public logo asset

The public header uses the owner-supplied PNG from `config/brand.php` through
ProductMark's explicit image option, with its intrinsic dimensions, accessible
name and responsive width. The privacy HTML fallback uses the same asset.
The attached lettering/tagline is preserved; no duplicate text is rendered.
[Asset provenance and verification](../audits/2026-10-12-public-logo/README.md).

## Public and contextual Help (2026-10-24)

FR-21/ADR-070 adds one public Help library and a shared header Help disclosure for
existing business workflows. Context suggestions, actual-screen handoffs and
feedback follow the same authorization, customer-first recovery and notification
contracts as the workspace. The module documents current unavailable features
without presenting internal APIs as usable screens. The reading layout, contents,
related guides and real screenshot dialog reuse the existing semantic design
system. No customer records enter search. [Help contract](help-center.md) and
[local verification/coverage gaps](../audits/2026-10-24-help-center/README.md) define
the maintenance boundary; this is not a claim of deployment or provider readiness.


## Batch photos and booking preferences (2026-11-01)

FR-02/03/09/19, ADR-077: optional gallery setup accepts several files in one
picker or drop, previews the selected images and adds them with one action.
Keep descriptions secondary, progress textual, failures recoverable and the
remaining selection intact. The account restriction and eight-photo limit apply.

Booking preferences uses two columns on desktop and one on phones. Plain labels
and context-sensitive hints explain price labels and who can book. Waitlist offers
and private appointment-link expiry share one named disclosure. Show working
controls only; the currently inert staff-gender-request checkbox is hidden while
its saved value remains untouched. Existing public booking behavior is preserved.
[Browser and test evidence](../audits/2026-11-01-gallery-booking-preferences/README.md).

## Subscription welcome offers — 2026-11-01

FR-01/19/20, ADR-078: admin Payments → Discounts & coupons has enabled/date/percent
controls, explicit generation and manual code entry. Owner Plan preserves a code
through invalid-code failure and includes exact first-payment savings and regular
renewal in the review. Public pricing calls out automatic first-payment savings.
Use the shared notices/dialogs; no success claim before confirmed provider state.
See [dated verification](../audits/2026-11-01-subscription-promotions/README.md).

### Offer presentation refinement — 2026-11-01

The owner's deployed screenshots showed full-width offer notices and coupon
entry separating subscription controls from their summary. Those now live inside
the price card: a gift icon, compact campaign/percentage strip, discounted first
payment, regular renewal and saving breakdown. Public pricing removes procedural
paragraphs. Owner coupon entry is a disclosure above Review subscription, with
real AppNotice validation feedback retained. [Desktop/mobile evidence](../audits/2026-11-01-offer-presentation/README.md).

## Crawlable article archive — 2026-11-04

PRD sections 1–4/12/15 and ADR-065: the public blog shows 12 eligible articles
per page, with a stable publication-date/ID order. When more articles exist,
Previous and Next are ordinary crawlable links in an Article pages navigation
region. A visible current-page indicator explains location; first/last pages do
not offer unavailable actions. Related actions wrap with shared 44px buttons and
12px gaps. A one-page or empty archive has no redundant pagination controls.

Page one keeps the clean `/blog` identity. Later pages have their own normalized
`?page=N` canonical, social URL and WebPage schema URL on the primary production
host. Tracking/private query values do not enter page identity or navigation.
Invalid or out-of-range pages return a non-indexable 404; empty first-page
resource guidance remains available. Draft, future, inactive, incomplete and
blocked articles never enter archive counts or results. This change makes older
articles discoverable; it does not claim Google indexing or rankings.

## Public product evidence and printable guides — 2026-11-05

Under ADR-065, use the existing HelpScreenshot disclosure for real public demo
screens on acquisition pages; retain labelled enlargement, modal Escape/close
and trigger focus return. Captions explain sample data and money-recording limits.
No customer relationship is inferred. Product proof and FAQs reuse existing
public tokens, FaqList and wrapping 12px action gaps with 44px touch targets.
Guide limitations use AppNotice. Printable guides retain the title and written
checklist while hiding navigation, action buttons and editorial illustrations.
The read-only walkthrough links each step to the actual feature and public Help;
it does not write example appointments into a visitor's business.

### Marketplace launch experience — 2026-11-14

MP-01/04/05: the empty global directory now uses the approved editorial launch
presentation, with useful category/guide destinations and an optional, confirmed
area-update request. A zero-result filter retains normal discovery recovery when
real supply exists elsewhere. Existing shared CD branding, AppNotice, action spacing,
mobile target sizes and restrained email presentation apply. Fixed shared action-icon
sizing prevents SVG expansion from compressing button labels. See the
[Marketplace module](marketplace.md#launch-stage-editorial-experience--2026-11-14)
and [local UI evidence](../audits/2026-11-14-marketplace-launch/README.md).

### Area signup refinement after owner review — 2026-11-14

MP-05 now subscribes immediately with explicit consent in a compact newsletter-style
form. Replace “Check your inbox”/confirmation gating with “You’re on the list” after
saving. Welcome email is informational. Duplicate signup is idempotent; mail failure
cannot turn saved signup into failure. The area-email footer must explain the real
purpose, without inherited account/sign-in instructions. Preserve entered work,
keyboard focus, mobile stacking and shared AppNotice recovery for storage failures.

### Free no-show calculator — 2026-11-16

FR-01/19/21: a public, ungated calculator provides a quick estimate with optional
refilled-slot, kept-payment and avoided-cost refinements. Clear earnings-at-risk
labels, assumptions and a deduction breakdown prevent gross missed appointment value
from being presented as guaranteed savings or profit. Local invalid/empty/zero states,
keyboard controls, shared copy feedback, clean link sharing and a relevant guide/
product handoff use the existing Business design contract. No entered figures enter
analytics, URLs or business records. See public-website module and calculator audit.

### Calculator wrapping repair — 2026-11-16

The owner's screenshot showed USD and visits splitting across lines. The input
previously claimed the whole flex row, squeezing adjacent text. Main and adjustment
inputs now flex into remaining space; affixes never shrink or wrap. Leading currency
and calendar boxes align, refinement-toggle icons retain their width, and breakdown
amounts stay together. Builds/math/server markup are checked; browser access remains
unavailable, so full visual certification is explicitly pending.

## Standard trial presentation — 2026-11-29

FR-01: signed-out header/mobile and pricing badges use shared trial-month props
(two months), with existing spacing, focus and action hierarchy. Existing account
trial notices retain their saved end date; paid users retain dashboard/subscription
actions. No new notification or recovery interaction is introduced.
