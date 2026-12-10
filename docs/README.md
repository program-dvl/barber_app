# Product documentation

This directory is the durable product and engineering memory for the salon SaaS.
It converts the approved Word PRD into searchable Markdown and provides the
smaller, implementation-facing documents that future Codex threads and human
developers should use.

Last structured review: 2026-10-24.

## Start here

For every new task:

1. Read `project-status.md` to distinguish implemented behavior from planned
   behavior.
2. Read the relevant file in `modules/`.
3. Follow its links into `product-requirements.md`.
4. Check `decisions.md` for resolved and unresolved choices.
5. Use `quality-and-testing.md` for the required evidence.
6. Apply the customer-first and notification/action layout rules in `../AGENTS.md`
   and `design-system.md` to every task; verify the reported failure journey.
7. Update the affected documents when the task changes behavior, architecture,
   scope, terminology, or verified status.

## Authority order

When documents disagree, use this order:

1. Approved requirement changes recorded in `product-requirements.md`
2. Accepted decisions in `decisions.md`
3. Module specifications in `modules/`
4. Architecture and quality guidance
5. Delivery prompts and historical notes

`project-status.md` is authoritative only for current implementation state.
Code and automated tests remain the final evidence that a claimed behavior
exists.

## Document map

Marketplace acquisition planning: [multi-industry local growth strategy](strategy/marketplace-local-growth-plan.md) and [separate-thread Codex prompt](prompts/marketplace-local-growth.md). These are planning artifacts, not shipped SEO or publication approval.

Sales partner reference: [Hamilton pilot sales brief](sales/hamilton-partner-sales-brief.md)
covers positioning, discovery, pricing, the current two-month offer,
assisted setup and presentation preparation. It does not change account trials.

AppSumo preparation: [Canada-first launch runbook and draft listing](deployment/appsumo-solo.md)
and [local redemption and booking evidence](audits/2026-12-10-appsumo-solo/README.md).

| Document | Purpose | Update trigger |
| --- | --- | --- |
| `product-requirements.md` | Canonical transcription of the complete Phase 1 PRD | Approved scope or acceptance change |
| `product-brief.md` | Fast product orientation, users, outcomes, scope, and commercial posture | Material product direction change |
| `project-status.md` | Verified current state, risks, and next recommended stage | Every completed implementation prompt |
| `architecture.md` | Current stack, Larafast reuse posture, target boundaries, and cross-cutting rules | Architecture or dependency decision |
| `domain-model.md` | Shared entities, relationships, state ownership, and invariants | Domain model change |
| `glossary.md` | Canonical business vocabulary | New or changed domain term |
| `quality-and-testing.md` | Quality attributes, testing strategy, and release evidence | Quality gate or test strategy change |
| `deployment/public-booking.md` | Primary booking host, fallback, migration and infrastructure verification | Booking routing or deployment changes |
| `public-booking-journey.md` | Implemented public flow, secure-link, waitlist, failure, and placeholder contract | Public booking, communications, or payment coordination change |
| `modules/marketplace.md` | Customer discovery/accounts/booking linkage, listing consent and booking inbox | Every Marketplace change |
| `modules/booking-presentation.md` | Optional salon gallery, portraits, owner image previews and public page presentation | Public salon or owner media workflow change |
| `modules/client-reviews.md` | Completed-visit private feedback, public consent and secure review links | Reviews, consent, public projection or owner feedback change |
| `roadmap.md` | Dependency-aware delivery sequence and prompt map | Stage ordering or scope change |
| `decisions.md` | Accepted decisions and unresolved choices | Any durable decision |
| `01-FRESHA-COMPETITIVE-GAP-ANALYSIS.md` through `05-IMPLEMENTATION-MASTER-PLAN.md` | Evidence-based 24–36 month competitive strategy, ecosystem, UX, and engineering blueprint; proposals do not override the approved PRD or accepted decisions | Material benchmark, strategy, sequencing, or future-scope change |
| `audits/*.md` | Dated evidence-backed repository, architecture, security, or adoption audits | Each completed audit or material re-audit |
| `frontsite/*.md` | Public acquisition IA, indexation, claims, entity, content, CTA, and crawl contracts | Every Phase 1.5 public-site prompt |
| `modules/subscription-billing.md` | Capacity pricing, local rate cards, owner billing review, invoices and SMS credits | Billing or messaging economics changes |
| `modules/business-setup.md` | Prepared starter data, operational readiness, reviewed setup edits and explicit online publication | Onboarding or business-wide configuration changes |
| `modules/scheduling-operations.md` | Calendar composition, capacity projection, reviewed commands and operational access | Calendar/scheduling changes |
| `modules/client-records.md` | Restored salon CRM aggregate, directory/profile projections, protected records and operational handoffs | Clients and Calendar/queue linkage changes |
| `modules/services.md` | Salon catalogue, categories, reviewed price/time/assignment changes and booking/commerce handoffs | Services configuration changes |
| `modules/team-availability.md` | Workforce workspace, regular/dated hours, exact impact review, service versions and operational access | Team, availability and assignment changes |
| `modules/communications.md` | Platform-managed client email/SMS, simple preferences, scoped history and reliable SES/Twilio delivery | Client messaging or provider/workspace change |
| `modules/reports.md` | Historical analytics, exact metric bases, scope, comparisons, capacity and export contracts | Reports or analytical projection changes |
| `modules/dashboard.md` | Permission-aware daily workspace projection, operations, time and performance contract | Dashboard behavior or data change |
| `modules/help-center.md` | Public product guidance, local search, contextual help, guarded application links and content/media maintenance | Every documented workflow or Help change |
| `modules/product-experience.md` | Shared presentation, terminology and interaction contract with dated route/screen evidence | Product-wide UI refinement |
| `modules/*.md` | Implementation-facing module boundaries and rules | Module behavior or interface change |
| `prompts/*.md` | Copy-ready prompts for separate implementation threads | Delivery strategy change |
| `support/*.md` | Tenant-safe diagnostic and recovery playbooks | New support-visible failure or recovery path |
| `release/*/` | Versioned launch evidence, gate decisions, owners, limitations, recovery, and sign-off state | Every release candidate or launch rehearsal |

Checkout and sale workflow specification: [modules/checkout-sales.md](modules/checkout-sales.md).

## Documentation maintenance rules

- Use requirement IDs such as `FR-06` in plans, tests, commits, and module docs.
- State whether a claim is planned, implemented, or verified.
- Avoid copying the same detailed rule into many files. Link to the canonical
  requirement and document only the module interpretation or decision.
- Never delete historical financial, inventory, consent, or audit behavior from
  the docs without recording the replacement decision.
- Use ISO dates (`YYYY-MM-DD`) and explicit time zones.
- Keep examples tenant-safe and free of real client data.
- Do not mark a checkbox complete without reproducible evidence.

## Original source review

The supplied `salon_mvp_prd.docx` was reviewed as a 32-page document with 17
top-level sections, 20 functional requirements, and 14 tables. The canonical
Markdown transcription preserves all sections, tables, priorities, acceptance
outcomes, deferred scope, quality attributes, scenarios, metrics, and launch
checks.

- [USD subscription and Stripe webhook setup](deployment/subscription-billing-stripe.md)
- [2026-10-11 billing redesign and Larafast reuse audit](audits/2026-10-11-billing/review.md)

- [Public capacity pricing and signup preferences](modules/public-pricing.md)

- [Google Maps location intelligence](modules/location-intelligence.md) and [Google Cloud setup](deployment/google-maps.md).

- [Public website content, claims and SEO](modules/public-website.md).
- [Google Search Console, crawl verification and robots recovery](deployment/search-indexing.md).
- [Article image uploads and editorial deployment checks](deployment/article-media.md).

- [Consent-based Google Analytics setup and recovery](deployment/google-analytics.md).

- [Owner-run pitch demo account and deployment guide](demo-account.md).
