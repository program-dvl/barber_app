# Product Hunt launch pages — 29 November 2026

Owner requested production publication before the 30 November Product Hunt launch. No scheduled automation is requested.

## Design and SEO

Walkthrough adds five accessible editorial choices and preserves the real demo screenshots/help links. Pricing adds a navy editorial section, connected capability labels and direct calculator opening. Contact adds an illustrative architectural scene and a mobile form shortcut without changing delivery/storage behavior. Titles target appointment scheduling software; contact retains its specific sales/setup intent. Existing canonical, structured data and sitemap plumbing remains authoritative. Generated scenes are not endorsements.

Google Search Central's title-link and SEO starter documentation informed descriptive, unique titles rather than keyword lists. Stripe's current refund support documentation confirms the stated approximate 5–10 business-day bank timeline after submission; no guaranteed bank credit date or internal response SLA is introduced.

Sources: https://developers.google.com/search/docs/appearance/title-link and https://developers.google.com/search/docs/fundamentals/seo-starter-guide ; https://support.stripe.com/questions/how-long-refunds-take-to-process .

## Policy

Owner authorized publishing the refund policy, removing non-effective draft presentation. Version 1.0 is effective 29 November 2026. Earlier purchase commitments and mandatory rights remain intact. Requests are assessed individually, cancellation does not itself refund the paid period, and independent businesses retain responsibility for their client payments. Online deposits/provider refunds remain unavailable. Terms retain their existing effective date, with plain-language security/provider wording. Public publication is not a certification of legal review or refund execution.

## Image

Built-in imagegen generation mode. Saved as `public/images/marketing/editorial/connected-day.webp`, 1200 × 800, 104,342 bytes. Original retained in the generation directory. Prompt: premium photoreal editorial architectural reception for an appointment business, limestone desk, navy chairs, cobalt vase, olive tree, ivory plaster, natural light; two professionals talking candidly; no screens, text, logos or pink; broad service-business setting rather than barber-specific styling.

## Local checks

- First focused run: 33 tests, 666 assertions passed.
- Broader Marketing, Registration and CapacityBilling run: 532 passed, three optional checks skipped; sole failure was the editorial image inventory increasing from six to seven. Updated inventory assertion and reran FrontsiteQualityTest; asset weight limits remain intact.
- Client/SSR production build and all 27 route budgets passed.
- Desktop walkthrough, pricing and contact inspected around 1440px. Mobile walkthrough interaction, contact validation, pricing calculator and both policy pages inspected around 390px. Mobile document widths matched viewport; no horizontal overflow. Contact validation focused the first invalid field. Pricing small-team preset selected five staff and updated the quote.
- Corrected walkthrough secondary-action contrast and pricing caption contrast. Added direct mobile contact form shortcut and made the editorial pricing link open the estimator.
- No actual production contact enquiry or payment was sent during QA.

Deployment evidence is recorded separately after verification.

## Release status

Release commit `c22c81b` pushed to `origin/master`. It includes the separately owner-approved two-month trial configuration/shared prop changes required by the pricing and CTA views; unrelated local sales materials, posters and seed/environment changes were left unstaged. Targeted FrontsiteQualityTest rerun passed three tests / 62 assertions. Initial production checks still returned the old refund review status after the push; no successful deployment is claimed. Forge currently requires sign-in, so deployment inspection/recovery needs an authenticated session.

## Production acceptance — 29 November 2026

Following the owner's deployment confirmation, all five production URLs returned HTTP 200 and the updated content. Initial HTML contains exactly one H1 and a self-canonical on each page. Walkthrough/pricing/contact have unique descriptions, index/follow directives, structured-data blocks and the new editorial image. Legal pages retain their existing intentional noindex/follow/noarchive policy. Both policies contain no review/non-effective labels; refund v1.0 displays 29 November 2026.

Live Chrome checks verified the walkthrough Finish choice updates its selected state and content, the pricing editorial shortcut opens the estimator, and the small-team preset selects five staff with a $52 first-month estimate under the currently displayed offer. The mobile contact shortcut reaches the form. All five mobile page widths matched 390/391px without horizontal overflow; walkthrough desktop composition was also reviewed. Temporary viewport overrides were reset. No live contact enquiry, payment or refund was submitted. These observations supersede the earlier pending-deployment note.
