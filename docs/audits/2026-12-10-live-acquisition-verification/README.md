# Deployed acquisition and email-flow verification — 9–10 December 2026

The owner reported deployment and requested live checks, especially signup,
email verification and demo requests. Public checks began on 9 December UTC;
the customer-local date rolled into 10 December during verification.

## Live pages and technical checks — verified

- Guest homepage shows the focused salon/barbershop copy and current title.
- Both industry pages expose the new real-product evidence, setup steps,
  US$29/month base before tax, one included location/bookable staff member,
  additional-cost explanation and the two-month/no-card/no-automatic-charge terms.
- The actual calendar image loaded at natural width 1,440px. Initial zero
  natural width occurred before lazy loading, not a persistent broken image.
- The barbershop trial link reached the updated registration form. The salon
  demo link reached `/book-demo#demo-result`, with the form visible after settling.
- At 360px, registration and the demo form had document width equal to viewport
  width. Empty signup retained the page and focused the required business name;
  empty demo submission showed useful field-specific validation messages.
- The expired-state Google callback returned registration with one readable
  AppNotice and the email form available. Successful Google OAuth was not tested.
- The [new post-deployment HTTP audit](public-http.json) checked all **147**
  sitemap URLs: **zero failures**. Robots, sitemap, response/metadata/canonical,
  server-readable content and JSON-LD syntax checks passed. This is not a Google
  ranking, field-performance, schema-eligibility or customer-activation result.

The local checkout at the start was `b724536`; the matching live behavior was
observed independently. The production server's exact Git SHA was not queried.

## Demo request and verification email — verified live

The owner supplied a controlled Gmail address for both release tests and the
six-digit code received there. The address and code are deliberately omitted
from this repository record. The business name and request were explicitly
marked as release verification, with a message that no meeting/customer lead
was intended.

Observed sequence:

1. Entered the marked test name/business, owner-approved email and explicit
   test message. Submitted once through the real public form.
2. The sending state disabled both actions, then showed six code fields,
   automatic verification, a ten-minute expiry and a disabled resend cooldown.
3. The owner reported the delivered code. Entered it once; the site displayed
   verification/sending progress and then **Your demo request is sent**.
4. Receipt reference: `6c0d6861-ff7b-4029-a553-0f9c104e2082`. The receipt correctly
   says a meeting is not booked until the team agrees a time with the requester.
5. In a separate new Chrome tab, the existing sales mailbox showed the matching
   message in **Inbox**, from `noreply@clipperdesk.com` to `sales@clipperdesk.com`.
   The body matched the reference, identified an email-verified live-demo request,
   and retained the explicit test/no-meeting instruction. Existing mail drafts
   and unrelated messages were not edited or sent.
6. Reloading the demo page restored the same sent receipt and reference.
   No second demo, new code or resend was requested.

This establishes test-code delivery to the owner-provided inbox, code acceptance,
the public sent outcome and primary sales-inbox delivery. The private BCC
recipient's inbox was not independently checked. The successful receipt alone
would not have established inbox delivery; that was observed separately.

One verified **test** enquiry now exists. It is not a customer, organic lead,
signup, booked demo or acquisition improvement. No payment, marketing
subscription, prospect outreach or public business publication was performed.
Do not delete the audit record or silently count it as a genuine lead.

## Signup and account email verification — pending required owner step

The real `/register` page is prepared with the same owner-approved address and
clearly labelled test business. Required-field behavior, current trial copy,
terms/privacy links and expired-Google recovery were checked. No password was
entered and no terms were accepted by the agent. **The test account has not yet
been created, so registration-email delivery, signed-link acceptance, trial
provisioning and account setup are not verified live.**

Browser security policy requires the owner to enter/confirm a new password and
complete submission; acceptance of the terms also belongs in that owner step.
The prepared signup is retained for takeover. After creation, return control at
the verification screen so the actual verification email/link and resulting
workspace/trial can be checked in the same browser session. Keep the test
business unpublished and distinguish it from real acquisition in operator counts.
Never store the password, one-time code or signed verification URL in audit docs.

## Terms-label finding and local fallback fix

On one cold reload the checkbox briefly exposed the translation key
`checkbox.terms`. On the next settled observation it correctly displayed the
agreement sentence and both legal links. No agreement was accepted during that
transient state. This was a real visible loading-state defect; the current
settled page was usable, not proof that the flash had been repaired.

Added `RegistrationTerms` locally: while the full translation is missing it
renders a readable English sentence with the real Terms/Privacy links. Once
available, the existing translated sentence and its ordering remain in use.
The required checkbox, checked value and backend acceptance rules are unchanged.

Verified locally: two Vue-renderer regression checks cover the missing-key
fallback and loaded translation/link order; 15 Registration/GoogleAuthentication
tests pass, one disabled-registration branch skips (185 assertions). Client/SSR
build, PHP style, diff checks and all 28 frontsite budgets pass. **This small
fallback correction is not deployed yet.** No production fix is claimed for it.

## Analytics and scope limits

The guest browser began with an existing optional-analytics choice and loaded
the tag on early public views. Those initial views may appear in GA and are
diagnostic activity. Rejected optional cookies before trial/demo testing; later
public, private registration and receipt documents had no Google tag script.
No trial-click/key-event receipt test was performed after rejection. This is
not a new internal-traffic filter or a complete production analytics audit.

The source mailer and delivery ledger remain unchanged. No production SSH/DB
access, trust bypass, environment edits, rate changes or bulk cleanup were used.
Live email verification here refers to the demo code only until the account
verification steps above have actually completed.
