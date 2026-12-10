# AppSumo Solo Lifetime acceptance — 2026-12-10

Scope: FR-01/02/13/19/20, [Solo Lifetime decision](../../decisions.md) and
[launch runbook](../../deployment/appsumo-solo.md). Test workspaces and codes
were synthetic. The two local rehearsals used separate databases and provider
configurations.

## Staging rehearsal with real providers

- An isolated local MySQL 8.0.42 schema ran all migrations. Chrome redeemed a
  private test code, displayed the resend cooldown and activated one Solo
  workspace through the signed verification route. The verification email was
  observed in the controlled inbox via Amazon SES. Activation used an
  equivalent staging-signed link generated separately from the inbox message.
- The buyer abandoned and resumed Stripe Sandbox Checkout, then completed a
  US$38 monthly upgrade using Stripe's Canadian test card. The app returned
  automatically to an active subscription. Stripe returned a paid test invoice
  with `livemode=false`, and MySQL recorded the active subscription. The signed
  cancellation event returned the workspace to Solo. A second buyer saw the
  corrected Solo review copy. Stripe declined that buyer's test card, and
  starting again expired the unpaid checkout without taking away Solo access.
- At a measured 400px width, a client booked a Canadian appointment without an
  SMS choice. The SES booking confirmation reached the controlled inbox with
  the same booking reference. MySQL recorded one client email against Solo.
- A simulated refund CSV revoked one code on apply and changed nothing on
  repeat. In Chrome the owner saw the refund and the records download link.
  The public page stopped taking new bookings and the existing appointment
  link still opened. The public production redemption URL returned HTTP 404.
- The separate native MySQL harness passed seven scenarios covering fresh
  migrations, interrupted migration recovery, simultaneous claims, the
  redemption/refund race, duplicate refunds, the final email allowance, the
  issue cap and Billing access after a permission-cache race. See the
  [repeatable rehearsal](../../../scripts/verify-appsumo-mysql.php).
- The local web server required a separate explicit storage path to isolate
  its permission cache from local development. The production release workflow
  goes directly from local rehearsal to a deployment with redemption disabled.
  Opening verification from the delivered message and the AppSumo partner
  review flow remain launch checks. No live Stripe charge, marketplace purchase
  or production deployment occurred during this rehearsal.

## Browser acceptance with local fixtures

- Chrome at 1440px and 360px: submitted a wrong code, retained the other inputs,
  corrected the code, saw email verification and the resend cooldown, followed
  the signed link from the local mail log, reloaded the activation receipt, and
  opened workspace setup and Solo Billing. Checked for layout overflow, mobile
  action height and spacing, absence of card/phone fields, and one code error.
- Used the normal signup at 1440px, opened its signed verification link, and
  found the ordinary dated trial in Billing. No Solo access was applied.
- At 360px, used the actual location picker with the keyboard. Confirmed the
  chosen active location, verified the picker cleared after save, and retained
  the other location's history. Participating appointments and open operations
  have separate blocked-change coverage in the feature tests.
- Applied a simulated AppSumo refund using the local refund service. Opened
  the revoked-license screen and Billing on both widths and downloaded the
  authenticated JSON archive. The public shop link displayed the pause and its
  telephone action. No new refund or transaction occurred on AppSumo.
- A published synthetic Solo shop at its email limit accepted a real booking
  through the 360px Chrome UI. The resulting booking stood, with email as the
  only selected channel. Processing its confirmation recorded the limit and no
  provider dispatch. The saved confirmation's native Manage appointment link
  opened the secure page by touch and keyboard. Messages showed the limit
  notices at both widths, with a working 44px Calendar action.

## Regression and release boundaries

- Focused billing, signup, Google authentication, public booking, marketplace
  and communication regressions passed **512 tests and 4,182 assertions**, with
  one conditional registration skip. The adjacent setup, booking, waitlist
  and walk-in run passed **85 tests and 951 assertions**. Client and SSR builds
  passed, along with the budgets for all 28 frontsite routes.
- Feature tests cover one claim, expiry and refund conflicts, real owner/tenant
  authorization, bounded mail retry, local refund reconciliation, retained
  exports, SMS queued before a downgrade, and the email month boundary.
  Stripe fixture tests use realistic clock precision, a paid upgrade, provider
  cancellation and replay, a replacement checkout, and late prior invoices.
- The wider suite encountered four OpenSSL random-state failures in the
  sandbox. All SES tests passed with an isolated writable OpenSSL configuration.
  Three demo seeder checks report unexpected marketplace jobs. The same three
  fail in a separate checkout of the unchanged base revision.
- After the MySQL and Solo review fixes, the focused billing, platform access
  and Solo communications run passed 404 tests and 3,165 assertions. The
  frontend billing run passed 64 checks, and the client and SSR builds passed.
