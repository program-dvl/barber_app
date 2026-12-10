<?php

use App\Domain\PlatformAccess\Models\Business;
use App\Domain\PlatformAccess\Models\Location;
use App\Http\Controllers\Access\StaffInvitationController;
use App\Http\Controllers\Auth\AppSumoRedemptionController;
use App\Http\Controllers\Auth\SocialiteController;
use App\Http\Controllers\Billing\AppSumoKeepLocationController;
use App\Http\Controllers\Billing\AppSumoRecordsExportController;
use App\Http\Controllers\Billing\BusinessBillingController;
use App\Http\Controllers\Billing\CapacityBillingController;
use App\Http\Controllers\Billing\PlatformBillingSupportController;
use App\Http\Controllers\Billing\StripeWebhookController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\ClientAttachmentDownloadController;
use App\Http\Controllers\ClientFormPublicController;
use App\Http\Controllers\CommunicationActionController;
use App\Http\Controllers\HelpCenterController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Invoices\DownloadInvoiceController;
use App\Http\Controllers\Marketing\FeatureController;
use App\Http\Controllers\Marketing\LegalDocumentController;
use App\Http\Controllers\Marketing\NoShowCalculatorController;
use App\Http\Controllers\Marketing\PricingController;
use App\Http\Controllers\Marketing\ProductTourController;
use App\Http\Controllers\Marketing\ResourceController;
use App\Http\Controllers\Marketing\SolutionController;
use App\Http\Controllers\Marketing\TrustController;
use App\Http\Controllers\Marketing\UseCaseController;
use App\Http\Controllers\OgImageController;
use App\Http\Controllers\Platform\PlatformOperationsController;
use App\Http\Controllers\Platform\SupportAccessController;
use App\Http\Controllers\PublicBooking\BookingBusinessController;
use App\Http\Controllers\PublicBooking\PublicAppointmentController;
use App\Http\Controllers\PublicBooking\PublicBookingFlowController;
use App\Http\Controllers\PublicBooking\PublicBookingPaymentController;
use App\Http\Controllers\PublicBooking\PublicBusinessMediaController;
use App\Http\Controllers\PublicBooking\PublicBusinessPhotoController;
use App\Http\Controllers\PublicBooking\PublicClientReviewsController;
use App\Http\Controllers\PublicBooking\PublicWaitlistController;
use App\Http\Controllers\Shop\AppointmentOperationsController;
use App\Http\Controllers\Shop\AppointmentReviewLinkController;
use App\Http\Controllers\Shop\BookingPreviewController;
use App\Http\Controllers\Shop\BusinessConfigurationController;
use App\Http\Controllers\Shop\BusinessPhotoController;
use App\Http\Controllers\Shop\CalendarController;
use App\Http\Controllers\Shop\CheckoutController;
use App\Http\Controllers\Shop\ClientRecords\ClientAttachmentController;
use App\Http\Controllers\Shop\ClientRecords\ClientController;
use App\Http\Controllers\Shop\ClientRecords\ClientDuplicateController;
use App\Http\Controllers\Shop\ClientRecords\ClientFormController;
use App\Http\Controllers\Shop\ClientRecords\ClientNoteController;
use App\Http\Controllers\Shop\ClientRecords\ClientPrivacyController;
use App\Http\Controllers\Shop\CommissionController;
use App\Http\Controllers\Shop\CommunicationSettingsController;
use App\Http\Controllers\Shop\DashboardController;
use App\Http\Controllers\Shop\DashboardRedirectController;
use App\Http\Controllers\Shop\InventoryController;
use App\Http\Controllers\Shop\LocationSetupController;
use App\Http\Controllers\Shop\OperationalExceptionController;
use App\Http\Controllers\Shop\PrintDailyScheduleController;
use App\Http\Controllers\Shop\ReportController;
use App\Http\Controllers\Shop\ScheduleBlockController;
use App\Http\Controllers\Shop\ServiceManagementController;
use App\Http\Controllers\Shop\SetupHoursController;
use App\Http\Controllers\Shop\StaffOperationsController;
use App\Http\Controllers\Shop\StaffPhotoController;
use App\Http\Controllers\Shop\TeamManagementController;
use App\Http\Controllers\Shop\WalkInQueueController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\Webhooks\AppointmentPaymentWebhookController;
use App\Http\Controllers\Webhooks\CommunicationWebhookController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Register the booking host before domain-less acquisition routes.
Route::get('/book', fn () => Inertia::render('Booking/Welcome'))->name('booking.welcome');
Route::get('/manage-appointment', fn () => Inertia::render('Booking/Manage'))->name('booking.manage');
// Domain matching uses the hostname; development URLs may also include a port.
Route::domain(parse_url('https://'.config('booking.host'), PHP_URL_HOST))->get('/{slug}', BookingBusinessController::class)
    ->where('slug', '(?!(?:'.implode('|', config('booking.reserved_slugs')).')$)[a-z0-9-]+')->name('booking.business');

$shopModules = [
    'calendar' => [
        'label' => 'Calendar',
        'description' => 'Coordinate appointments, staff availability, and physical resources with explicit local-time context.',
        'requirements' => 'FR-06 and FR-07',
        'nonGoal' => 'No appointment, availability, capacity, or rescheduling behavior is included in this shell delivery.',
    ],
    'walk-in-queue' => [
        'label' => 'Walk-in Queue',
        'description' => 'Keep front-desk arrivals and waiting clients visible on touch-friendly screens.',
        'requirements' => 'FR-08',
        'nonGoal' => 'No waiting-time calculation, assignment, or appointment conversion is included in this shell delivery.',
    ],
    'checkout-sales' => [
        'label' => 'Checkout / Sales',
        'description' => 'Close completed services with traceable totals, tenders, receipts, and adjustments.',
        'requirements' => 'FR-14, FR-15, and FR-17',
        'nonGoal' => 'No cart, payment, refund, tax, tip, deposit, commission, or receipt behavior is included in this shell delivery.',
    ],
    'inventory' => [
        'label' => 'Inventory',
        'description' => 'Prepare lightweight retail stock visibility with durable movement history.',
        'requirements' => 'FR-16',
        'nonGoal' => 'No product, stock movement, low-stock, retail sale, or adjustment behavior is included in this shell delivery.',
    ],
    'reports' => [
        'label' => 'Reports',
        'description' => 'Prepare operational, sales, tax, payment, staff, and export surfaces with clear filters.',
        'requirements' => 'FR-18',
        'nonGoal' => 'No metrics, projections, financial totals, reconciliation, or exports are included in this shell delivery.',
    ],
    'settings' => [
        'label' => 'Settings',
        'description' => 'Prepare business, location, policy, notification, security, and audit settings.',
        'requirements' => 'FR-02, FR-03, and FR-19',
        'nonGoal' => 'No business, location, policy, provider, audit, or security configuration behavior is included in this shell delivery.',
    ],
    'subscription-billing' => [
        'label' => 'Subscription & Billing',
        'description' => 'Prepare business-owned SaaS billing and entitlement visibility separately from appointment payments.',
        'requirements' => 'FR-01',
        'nonGoal' => 'No plan selection, subscription provider, invoice, trial, entitlement, or billing lifecycle is included in this shell delivery.',
    ],
];

$platformModules = [
    'businesses' => ['label' => 'Businesses', 'description' => 'Tenant lifecycle and safe business search.'],
    'subscriptions' => ['label' => 'Subscriptions', 'description' => 'Normalized subscription state and recovery operations.'],
    'plans-entitlements' => ['label' => 'Plans & entitlements', 'description' => 'Server-enforced capabilities and numeric limits independent of plan names.'],
    'payments-invoices' => ['label' => 'Payments & invoices', 'description' => 'SaaS billing evidence and provider reconciliation.'],
    'coupons' => ['label' => 'Coupons', 'description' => 'Commercial discount configuration and audit history.'],
    'support-access' => ['label' => 'Support access', 'description' => 'Reasoned, scoped, expiring, visible, and audited tenant support grants.'],
    'notification-logs' => ['label' => 'Notification logs', 'description' => 'Tenant-safe delivery attempts, failures, and replay evidence.'],
    'system-health' => ['label' => 'System health', 'description' => 'Queue, webhook, provider, backup, and service health.'],
    'feature-flags' => ['label' => 'Feature flags', 'description' => 'Explicit, monitored platform capability controls.'],
    'audit-logs' => ['label' => 'Audit logs', 'description' => 'Immutable evidence for sensitive platform operations.'],
];

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

require __DIR__.'/marketplace.php';

Route::get('/business', fn () => redirect()->route('marketing.home', [], 301))->name('marketing.business-entry');
Route::get('/', [HomeController::class, 'index'])->name('marketing.home');
Route::get('/features', [FeatureController::class, 'index'])->name('marketing.features');
Route::get('/features/product-walkthrough', ProductTourController::class)->name('marketing.product-tour');
Route::get('/pricing', PricingController::class)->name('marketing.pricing');
Route::get('/book-demo', [\App\Http\Controllers\Marketing\LiveDemoController::class, 'index'])->name('marketing.live-demo');
Route::post('/book-demo/code', [\App\Http\Controllers\Marketing\LiveDemoController::class, 'send'])->middleware('throttle:20,1')->name('marketing.live-demo.send');
Route::post('/book-demo/reset', [\App\Http\Controllers\Marketing\LiveDemoController::class, 'reset'])->middleware('throttle:20,1')->name('marketing.live-demo.reset');
Route::post('/book-demo/verify', [\App\Http\Controllers\Marketing\LiveDemoController::class, 'verify'])->middleware('throttle:20,1')->name('marketing.live-demo.verify');
Route::get('/contact', [\App\Http\Controllers\Marketing\ContactController::class, 'index'])->name('marketing.contact');
Route::post('/contact', [\App\Http\Controllers\Marketing\ContactController::class, 'store'])->name('marketing.contact.store');
Route::post('/contact/new', [\App\Http\Controllers\Marketing\ContactController::class, 'createAnother'])->name('marketing.contact.new');
Route::get('/company', [TrustController::class, 'company'])->name('marketing.company');
Route::get('/security', [TrustController::class, 'security'])->name('marketing.security');
Route::get('/terms-of-service', [LegalDocumentController::class, 'terms'])->name('terms.show');
Route::get('/privacy-policy', [LegalDocumentController::class, 'privacy'])->name('policy.show');
Route::get('/refund-policy', [LegalDocumentController::class, 'refund'])->name('refund.show');
Route::prefix('redeem/appsumo')->name('appsumo.')->group(function (): void {
    Route::get('/', [AppSumoRedemptionController::class, 'show'])->name('redeem');
    Route::get('/sign-in', [AppSumoRedemptionController::class, 'signIn'])->name('sign-in');
    Route::post('/', [AppSumoRedemptionController::class, 'redeem'])->middleware('throttle:6,1,appsumo-redeem:')->name('redeem.store');
    Route::post('/resend', [AppSumoRedemptionController::class, 'resend'])->middleware(['auth:web', 'throttle:4,1,appsumo-resend:'])->name('resend');
});
Route::get('/auth/callback/google', [SocialiteController::class, 'callback'])->middleware('throttle:10,1')->name('auth.google.callback');
Route::middleware(['guest', 'throttle:10,1'])->group(function (): void {
    Route::get('/auth/google/redirect', [SocialiteController::class, 'redirect'])->name('auth.google.redirect');
    Route::post('/auth/google/register', [SocialiteController::class, 'completeRegistration'])->name('auth.google.register');
});
Route::prefix('help')->name('help.')->group(function (): void {
    Route::get('/', [HelpCenterController::class, 'index'])->name('index');
    Route::get('/search', [HelpCenterController::class, 'search'])->middleware('throttle:help-search')->name('search');
    Route::get('/category/{category}', [HelpCenterController::class, 'category'])->where('category', '[a-z0-9-]+')->name('category');
    Route::get('/articles/{slug}', [HelpCenterController::class, 'article'])->where('slug', '[a-z0-9-]+')->name('article');
    Route::post('/articles/{slug}/feedback', [HelpCenterController::class, 'feedback'])->where('slug', '[a-z0-9-]+')->middleware('throttle:help-feedback')->name('feedback');
    Route::get('/open/{action}', [HelpCenterController::class, 'open'])->where('action', '[a-z0-9-]+')
        ->middleware(['auth:web', config('jetstream.auth_session'), 'verified'])->name('open');
});
Route::get('/tools/no-show-calculator', NoShowCalculatorController::class)->name('marketing.tools.no-show');
Route::get('/resources', [ResourceController::class, 'index'])->name('marketing.resources');
Route::get('/guides/{guide}', [ResourceController::class, 'guide'])->where('guide', '[a-z0-9-]+')->name('marketing.guides.show');
Route::get('/features/{feature}', [FeatureController::class, 'show'])
    ->where('feature', '[a-z0-9-]+')
    ->name('marketing.features.show');
Route::get('/solutions', [SolutionController::class, 'index'])->name('marketing.solutions');
Route::get('/solutions/{solution}', [SolutionController::class, 'show'])
    ->where('solution', '[a-z0-9-]+')
    ->name('marketing.solutions.show');
Route::get('/use-cases', [UseCaseController::class, 'index'])->name('marketing.use-cases');
Route::get('/use-cases/{useCase}', [UseCaseController::class, 'show'])
    ->where('useCase', '[a-z0-9-]+')
    ->name('marketing.use-cases.show');
Route::get('/book/{slug}', BookingBusinessController::class)->where('slug', '[a-z0-9-]+')->name('booking.business.fallback');
Route::get('/book/{slug}/media/{kind}', PublicBusinessMediaController::class)
    ->where(['slug' => '[a-z0-9-]+', 'kind' => 'logo|cover'])
    ->name('public.booking.media');
Route::get('/book/{slug}/photos/{photo}', PublicBusinessPhotoController::class)
    ->where('slug', '[a-z0-9-]+')->name('public.booking.photos.media');
Route::get('/book/{slug}/reviews', PublicClientReviewsController::class)
    ->where('slug', '[a-z0-9-]+')->middleware('throttle:30,1')->name('public.booking.reviews');
Route::get('/book/{slug}/staff/{staff}/photo/{version}', [StaffPhotoController::class, 'publicShow'])
    ->where(['slug' => '[a-z0-9-]+', 'version' => '[a-f0-9]{24}'])->name('public.booking.staff-photo');
Route::middleware('throttle:30,1')->prefix('/book/{slug}')->where(['slug' => '[a-z0-9-]+'])->group(function (): void {
    Route::post('/flows', [PublicBookingFlowController::class, 'start'])->name('public.booking.start');
    Route::post('/availability', [PublicBookingFlowController::class, 'search'])->name('public.booking.search');
    Route::post('/resume', [PublicBookingFlowController::class, 'resume'])->name('public.booking.resume');
});

Route::middleware('throttle:10,1')->prefix('/book/{slug}')->where(['slug' => '[a-z0-9-]+'])->group(function (): void {
    Route::post('/hold', [PublicBookingFlowController::class, 'hold'])->name('public.booking.hold');
    Route::post('/details', [PublicBookingFlowController::class, 'details'])->name('public.booking.details');
    Route::post('/release', [PublicBookingFlowController::class, 'release'])->name('public.booking.release');
    Route::post('/confirm', [PublicBookingFlowController::class, 'confirm'])->name('public.booking.confirm');
    Route::post('/deposit-payment', [PublicBookingPaymentController::class, 'store'])->name('public.booking.deposit-payment');
    Route::post('/waitlist', [PublicWaitlistController::class, 'store'])->name('public.waitlist.store');
});
Route::middleware('throttle:20,1')->where(['token' => '[a-f0-9]{64}', 'purpose' => 'reschedule|cancel|rebook|contact|waitlist|payment_status|review'])->group(function (): void {
    Route::get('/appointments/secure/{token}', [PublicAppointmentController::class, 'view'])->name('public.appointment.view');
    Route::get('/appointments/secure/{token}/calendar', [PublicAppointmentController::class, 'calendar'])->name('public.appointment.calendar');
    Route::post('/appointments/secure/{token}/reschedule-times', [PublicAppointmentController::class, 'availability'])->name('public.appointment.availability');
    Route::get('/appointments/secure/{token}/{purpose}', [PublicAppointmentController::class, 'action'])->name('public.appointment.action');
    Route::post('/appointments/secure/{token}/{purpose}', [PublicAppointmentController::class, 'mutate'])->name('public.appointment.mutate');
    Route::get('/waitlist-offers/{token}', [PublicWaitlistController::class, 'offer'])->name('public.waitlist.offer');
    Route::post('/waitlist-offers/{token}/claim', [PublicWaitlistController::class, 'claim'])->name('public.waitlist.claim');
});
Route::middleware('throttle:20,1')->where(['token' => '[a-f0-9]{64}'])->group(function (): void {
    Route::get('/client-forms/secure/{token}', [ClientFormPublicController::class, 'view'])->name('client-forms.view');
    Route::post('/client-forms/secure/{token}', [ClientFormPublicController::class, 'submit'])->name('client-forms.submit');
    Route::get('/client-files/{token}', ClientAttachmentDownloadController::class)->name('client-attachments.download');
});
Route::get('/client-forms/completed', fn () => Inertia::render('Booking/ClientFormCompleted'))->name('client-forms.completed');
Route::middleware('throttle:10,1')->where(['token' => '[A-Za-z0-9]{64}'])->group(function (): void {
    Route::get('/staff-invitations/{token}', [StaffInvitationController::class, 'show'])
        ->name('staff-invitations.show');
    Route::post('/staff-invitations/{token}/register', [StaffInvitationController::class, 'register'])
        ->name('staff-invitations.register');
});
Route::get('/sitemap.xml', [SitemapController::class, 'xml'])->name('sitemap.xml');
Route::get('/sitemap', [SitemapController::class, 'legacy'])->name('sitemap');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');
// Retain route identities and historical records without publishing boilerplate.
Route::get('changelog', fn () => abort(410))->name('changelog');
Route::get('coming-soon', fn () => abort(410))->name('coming-soon');
Route::post('coming-soon', fn () => abort(410))->name('coming-soon.store');

Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{article:slug}', [BlogController::class, 'article'])->name('blog.article');

Route::get('/roadmap', fn () => abort(410))->name('roadmap.index');

if (app()->environment('local')) {
    Route::get('og-image/{title?}/{description?}', OgImageController::class)->name('og-image');
    Route::get('og-image-testing', fn () => view('seo.image', ['title' => config('brand.product_name').' preview', 'description' => 'Local preview only.']));
}

Route::post('billing/webhooks/stripe', StripeWebhookController::class)->name('billing.webhooks.stripe');
Route::post('payments/webhooks/stripe', AppointmentPaymentWebhookController::class)->name('payments.webhooks.stripe');
Route::post('communications/webhooks/ses', [CommunicationWebhookController::class, 'ses'])->name('communications.webhooks.ses');
Route::post('communications/webhooks/resend', [CommunicationWebhookController::class, 'resend'])->name('communications.webhooks.resend');
Route::post('communications/webhooks/twilio', [CommunicationWebhookController::class, 'twilio'])->name('communications.webhooks.twilio');
Route::post('communications/webhooks/twilio/inbound', [CommunicationWebhookController::class, 'twilioInbound'])->name('communications.webhooks.twilio.inbound');
Route::post('api/webhooks/twilio/status', [CommunicationWebhookController::class, 'twilio'])->name('communications.webhooks.twilio.status');
Route::post('api/webhooks/twilio/inbound', [CommunicationWebhookController::class, 'twilioInbound'])->name('communications.webhooks.twilio.inbound.public');
Route::match(['get', 'post'], 'communications/actions/{link}', CommunicationActionController::class)->name('communications.action');
Route::match(['get', 'post'], 's/{code}', [CommunicationActionController::class, 'short'])
    ->where('code', '[A-Za-z0-9_-]{22}')->middleware('throttle:communication-actions')->name('communications.action.short');

Route::middleware([
    'auth:web',
    config('jetstream.auth_session'),
    'verified',
])->group(function () use ($platformModules, $shopModules) {
    // Here goes your auth user endpoints
    Route::get('/dashboard', DashboardRedirectController::class)->name('dashboard');
    Route::get('/app/interface-patterns', fn () => Inertia::render('DesignSystem/Patterns'))
        ->name('design-system.patterns');

    Route::prefix('businesses/{business:public_id}')
        ->middleware(['tenant', 'subscription.access'])
        ->scopeBindings()
        ->group(function () use ($shopModules): void {
            Route::get('/dashboard', DashboardController::class)->name('business.dashboard');

            Route::get('/app/marketplace', [\App\Http\Controllers\Marketplace\BusinessMarketplaceController::class, 'index'])->middleware('workspace.feature:marketplace')->name('business.marketplace.index');
            Route::get('/app/marketplace/settings', [\App\Http\Controllers\Marketplace\BusinessMarketplaceController::class, 'settings'])->name('business.marketplace.settings');
            Route::get('/app/marketplace/outcomes', \App\Http\Controllers\Marketplace\GrowthReportController::class)->name('business.marketplace.outcomes');
            Route::post('/app/marketplace/publication', [\App\Http\Controllers\Marketplace\BusinessMarketplaceController::class, 'publication'])->name('business.marketplace.publication');
            Route::patch('/app/marketplace/listing', [\App\Http\Controllers\Marketplace\BusinessMarketplaceController::class, 'listing'])->name('business.marketplace.listing');
            Route::get('/app/marketplace/preview', [\App\Http\Controllers\Marketplace\BusinessMarketplaceController::class, 'preview'])->name('business.marketplace.preview');
            Route::get('/app/marketplace/messages/{appointment}', [\App\Http\Controllers\Marketplace\BusinessMarketplaceController::class, 'thread'])->name('business.marketplace.thread');
            Route::post('/app/marketplace/messages/{appointment}', [\App\Http\Controllers\Marketplace\BusinessMarketplaceController::class, 'message'])->middleware('throttle:10,1')->name('business.marketplace.message');

            Route::get('/app/calendar', CalendarController::class)->middleware('workspace.feature:calendar')->name('business.calendar');
            Route::get('/app/calendar/clients', [CalendarController::class, 'clients'])->name('business.calendar.clients');
            Route::get('/app/calendar/print', PrintDailyScheduleController::class)->name('business.calendar.print');
            Route::post('/appointments', [AppointmentOperationsController::class, 'store'])->name('business.appointments.store');
            Route::patch('/appointments/{appointment}/status', [AppointmentOperationsController::class, 'transition'])->name('business.appointments.status');
            Route::post('/appointments/{appointment}/replace', [AppointmentOperationsController::class, 'replace'])->name('business.appointments.replace');
            Route::post('/appointments/{appointment}/copy', [AppointmentOperationsController::class, 'copy'])->name('business.appointments.copy');
            Route::patch('/appointments/{appointment}/notes', [AppointmentOperationsController::class, 'notes'])->name('business.appointments.notes');
            Route::post('/appointments/{appointment}/exceptions', [OperationalExceptionController::class, 'appointment'])->name('business.appointments.exceptions');
            Route::post('/schedule-blocks', ScheduleBlockController::class)->name('business.schedule-blocks.store');
            Route::post('/operational-exceptions/closure', [OperationalExceptionController::class, 'closure'])->name('business.operational-exceptions.closure');
            Route::get('/app/checkout-sales', [CheckoutController::class, 'index'])->middleware('workspace.feature:checkout-sales')->name('business.checkout.index');
            Route::get('/appointments/{appointment}/checkout', [CheckoutController::class, 'visit'])->name('business.checkout.visit');
            Route::get('/appointments/{appointment}/checkout/catalogue', [CheckoutController::class, 'catalogue'])->name('business.checkout.catalogue');
            Route::post('/appointments/{appointment}/checkout/preview', [CheckoutController::class, 'preview'])->name('business.checkout.preview');
            Route::post('/appointments/{appointment}/checkout/prepare', [CheckoutController::class, 'prepare'])->name('business.checkout.prepare');
            Route::get('/sales/{sale}', [CheckoutController::class, 'show'])->name('business.checkout.show');
            Route::post('/sales/{sale}/deposits', [CheckoutController::class, 'applyDeposit'])->name('business.checkout.deposit');
            Route::post('/sales/{sale}/payments', [CheckoutController::class, 'payments'])->name('business.checkout.payments');
            Route::post('/appointments/{appointment}/checkout', [CheckoutController::class, 'open'])->name('business.checkout.open');
            Route::post('/sales/{sale}/tenders', [CheckoutController::class, 'tender'])->name('business.checkout.tender');
            Route::post('/sales/{sale}/payments/{payment}/refunds', [CheckoutController::class, 'refund'])->name('business.checkout.refund');
            Route::post('/sales/{sale}/receipt-email', [CheckoutController::class, 'sendReceipt'])->name('business.checkout.receipt-email');
            Route::get('/sales/{sale}/receipt', [CheckoutController::class, 'receipt'])->name('business.checkout.receipt');
            Route::post('/locations/{location}/cash-close', [CheckoutController::class, 'close'])->name('business.cash-close.store');

            Route::get('/app/inventory', [InventoryController::class, 'index'])->middleware(['workspace.feature:inventory', 'entitlement:inventory.enabled,read'])->name('business.inventory.index');
            Route::post('/inventory/products', [InventoryController::class, 'store'])->middleware('entitlement:inventory.enabled,use')->name('business.inventory.products.store');
            Route::post('/inventory/products/import', [InventoryController::class, 'import'])->middleware('entitlement:inventory.enabled,import')->name('business.inventory.import');
            Route::get('/inventory/products/export', [InventoryController::class, 'export'])->middleware('entitlement:inventory.enabled,read')->name('business.inventory.export');
            Route::post('/inventory/products/{product}/receipts', [InventoryController::class, 'receipt'])->middleware('entitlement:inventory.enabled,use')->name('business.inventory.receipts.store');
            Route::post('/inventory/products/{product}/adjustments', [InventoryController::class, 'adjustment'])->middleware('entitlement:inventory.enabled,use')->name('business.inventory.adjustments.store');

            Route::get('/app/reports', [ReportController::class, 'index'])->middleware('workspace.feature:reports')->name('business.reports.index');
            Route::get('/app/reports/print', [ReportController::class, 'print'])->name('business.reports.print');
            Route::post('/report-exports', [ReportController::class, 'export'])->middleware('entitlement:reporting.advanced,use')->name('business.report-exports.store');
            Route::get('/report-exports/{reportExport}', [ReportController::class, 'exportStatus'])->name('business.report-exports.show');
            Route::get('/report-exports/{reportExport}/download', [ReportController::class, 'download'])->name('business.report-exports.download');
            Route::post('/commission-rules', [CommissionController::class, 'rule'])->name('business.commission-rules.store');
            Route::get('/staff/{staff}/statement', [CommissionController::class, 'statement'])->name('business.staff.statement');
            Route::post('/staff/{staff}/statement-adjustments', [CommissionController::class, 'adjust'])->name('business.staff.statement-adjustments.store');
            Route::post('/payroll-exports', [CommissionController::class, 'payroll'])->name('business.payroll-exports.store');

            Route::get('/app/walk-in-queue', [WalkInQueueController::class, 'index'])->middleware('workspace.feature:walk-in-queue')->name('business.walk-ins.index');
            Route::get('/walk-ins/clients/search', [WalkInQueueController::class, 'searchClients'])->name('business.walk-ins.clients.search');
            Route::post('/walk-ins', [WalkInQueueController::class, 'store'])->name('business.walk-ins.store');
            Route::post('/walk-ins/reorder', [WalkInQueueController::class, 'reorder'])->name('business.walk-ins.reorder');
            Route::get('/walk-ins/{walkIn}/readiness', [WalkInQueueController::class, 'readiness'])->name('business.walk-ins.readiness');
            Route::patch('/walk-ins/{walkIn}/assign', [WalkInQueueController::class, 'assign'])->name('business.walk-ins.assign');
            Route::post('/walk-ins/{walkIn}/notify', [WalkInQueueController::class, 'notify'])->name('business.walk-ins.notify');
            Route::post('/walk-ins/{walkIn}/start', [WalkInQueueController::class, 'start'])->name('business.walk-ins.start');
            Route::post('/walk-ins/{walkIn}/leave', [WalkInQueueController::class, 'leave'])->name('business.walk-ins.leave');

            Route::get('/app/clients', [ClientController::class, 'index'])->middleware('workspace.feature:clients')->name('business.clients.index');
            Route::post('/clients', [ClientController::class, 'store'])->name('business.clients.store');
            Route::get('/clients/matches', [ClientController::class, 'matches'])->name('business.clients.matches');
            Route::get('/app/clients/{client}', [ClientController::class, 'show'])->name('business.clients.show');
            Route::patch('/clients/{client}', [ClientController::class, 'update'])->name('business.clients.update');
            Route::post('/clients/{client}/notes', [ClientNoteController::class, 'store'])->name('business.clients.notes.store');
            Route::post('/clients/{client}/attachments', [ClientAttachmentController::class, 'store'])->name('business.clients.attachments.store');
            Route::post('/clients/{client}/attachments/{attachment}/link', [ClientAttachmentController::class, 'link'])->name('business.clients.attachments.link');
            Route::get('/client-duplicates/{candidate}/preview', [ClientDuplicateController::class, 'preview'])->name('business.clients.duplicates.preview');
            Route::post('/client-duplicates/{candidate}/merge', [ClientDuplicateController::class, 'merge'])->name('business.clients.duplicates.merge');
            Route::post('/client-form-templates/publish', [ClientFormController::class, 'publish'])->name('business.clients.forms.publish');
            Route::post('/clients/{client}/form-requests', [ClientFormController::class, 'request'])->name('business.clients.forms.request');
            Route::post('/clients/{client}/privacy-requests', [ClientPrivacyController::class, 'store'])->name('business.clients.privacy.store');
            Route::post('/clients/{client}/privacy-requests/{privacyRequest}/process', [ClientPrivacyController::class, 'process'])->name('business.clients.privacy.process');

            Route::get('/app/communications', [CommunicationSettingsController::class, 'page'])->middleware('workspace.feature:communications')->name('business.communications.page');
            Route::get('/communications/history', [CommunicationSettingsController::class, 'history'])->name('business.communications.history');
            Route::get('/communications/example', [CommunicationSettingsController::class, 'example'])->name('business.communications.example');
            Route::get('/communications/settings', [CommunicationSettingsController::class, 'index'])->name('business.communications.index');
            Route::patch('/communications/settings', [CommunicationSettingsController::class, 'update'])->name('business.communications.update');
            Route::post('/communications/senders/branded', [CommunicationSettingsController::class, 'requestBrandedSender'])->name('business.communications.senders.branded');
            Route::post('/communications/conversations/{communicationConversation}/reply', [CommunicationSettingsController::class, 'reply'])->name('business.communications.conversations.reply');
            Route::post('/communications/templates', [CommunicationSettingsController::class, 'storeTemplate'])->name('business.communications.templates.store');
            Route::post('/communications/templates/{communicationTemplate}/preview', [CommunicationSettingsController::class, 'preview'])->name('business.communications.templates.preview');
            Route::post('/communications/templates/{communicationTemplate}/publish', [CommunicationSettingsController::class, 'publish'])->name('business.communications.templates.publish');
            Route::get('/communications/messages/{communicationMessage}', [CommunicationSettingsController::class, 'diagnostic'])->name('business.communications.messages.show');
            Route::post('/communications/messages/{communicationMessage}/replay', [CommunicationSettingsController::class, 'replay'])->name('business.communications.messages.replay');

            Route::get('/app/locations', [LocationSetupController::class, 'index'])->middleware('workspace.feature:settings')->name('business.locations.index');
            Route::post('/activation/locations', [LocationSetupController::class, 'store'])->name('business.locations.activation.store');

            Route::get('/app/team', [TeamManagementController::class, 'index'])->middleware('workspace.feature:staff')->name('business.team.index');
            Route::post('/team/staff/{staffProfile}/schedule/preview', [StaffOperationsController::class, 'preview'])->name('business.team.schedule.preview');
            Route::put('/team/staff/{staffProfile}/schedule', [StaffOperationsController::class, 'schedule'])->name('business.team.schedule.update');
            Route::patch('/team/staff/{staffProfile}/profile', [StaffOperationsController::class, 'profile'])->name('business.team.profile.update');
            Route::post('/team/staff/{staffProfile}/photo', [StaffPhotoController::class, 'store'])->name('business.team.photo.store');
            Route::delete('/team/staff/{staffProfile}/photo', [StaffPhotoController::class, 'destroy'])->name('business.team.photo.destroy');
            Route::get('/team/staff/{staffProfile}/photo/{version}', [StaffPhotoController::class, 'show'])->where('version', '[a-f0-9]{24}')->name('business.team.photo.show');
            Route::post('/appointments/{appointment}/review-email', [AppointmentReviewLinkController::class, 'send'])->name('business.appointments.review-email');
            Route::post('/appointments/{appointment}/review-link', AppointmentReviewLinkController::class)->middleware('throttle:10,1')->name('business.appointments.review-link');
            Route::put('/team/staff/{staffProfile}/services', [StaffOperationsController::class, 'services'])->name('business.team.services.update');
            Route::post('/activation/providers', [TeamManagementController::class, 'store'])->name('business.team.providers.store');
            Route::post('/team/staff/{staffProfile}/invite', [TeamManagementController::class, 'inviteAccess'])->name('business.team.staff.invite');
            Route::patch('/team/memberships/{membership}/access', [TeamManagementController::class, 'updateAccess'])->name('business.team.memberships.access.update');
            Route::post('/team/memberships/{membership}/restore', [TeamManagementController::class, 'restoreAccess'])->name('business.team.memberships.access.restore');
            Route::delete('/team/memberships/{membership}/access', [TeamManagementController::class, 'revokeAccess'])->name('business.team.memberships.access.destroy');
            Route::get('/app/activity', [TeamManagementController::class, 'activity'])->middleware('workspace.feature:activity')->name('business.activity.index');

            Route::post('/app/service-categories', [ServiceManagementController::class, 'category'])->name('business.services.categories.save');
            Route::put('/app/service-categories/order', [ServiceManagementController::class, 'categoryOrder'])->name('business.services.categories.order');
            Route::get('/app/services', [ServiceManagementController::class, 'index'])->middleware('workspace.feature:services')->name('business.services.index');
            Route::post('/activation/services', [ServiceManagementController::class, 'store'])->name('business.services.store');
            Route::put('/activation/services/{service}', [ServiceManagementController::class, 'update'])->name('business.services.update');
            Route::patch('/activation/services/{service}/status', [ServiceManagementController::class, 'status'])->name('business.services.status');

            Route::get('/app/{module}', function (Business $business, string $module) use ($shopModules) {
                abort_unless(isset($shopModules[$module]), 404);

                return Inertia::render('Shop/ModulePlaceholder', [
                    'businessLabel' => $business->name,
                    'module' => $shopModules[$module],
                ]);
            })->middleware('workspace.feature:module')->where('module', implode('|', array_keys($shopModules)))->name('shop.module');

            Route::get('/locations/{location}', function (Business $business, Location $location) {
                return response()->json([
                    'public_id' => $location->public_id,
                    'business_public_id' => $business->public_id,
                    'name' => $location->name,
                    'time_zone' => $location->time_zone,
                ]);
            })->middleware('can:view,location')->name('business.locations.show');

            Route::post('/staff-invitations', [StaffInvitationController::class, 'store'])
                ->name('staff-invitations.store');
            Route::delete('/staff-invitations/{invitation}', [StaffInvitationController::class, 'destroy'])
                ->name('staff-invitations.destroy');

            Route::prefix('configuration')->name('business.configuration.')->group(function (): void {
                Route::get('/', [BusinessConfigurationController::class, 'show'])->middleware('workspace.feature:settings')->name('show');
                Route::patch('/guided-onboarding', [BusinessConfigurationController::class, 'saveGuidedOnboarding'])->name('guided-onboarding.update');
                Route::post('/guided-onboarding/complete', [BusinessConfigurationController::class, 'completeGuidedOnboarding'])->name('guided-onboarding.complete');
                Route::patch('/profile', [BusinessConfigurationController::class, 'updateProfile'])->name('profile.update');
                Route::post('/setup/locations/{location}/hours/review', [SetupHoursController::class, 'review'])->name('setup-hours.review');
                Route::put('/setup/locations/{location}/hours', [SetupHoursController::class, 'save'])->name('setup-hours.save');
                Route::post('/branding', [BusinessConfigurationController::class, 'uploadBrandAsset'])->name('branding.store');
                Route::delete('/branding/{kind}', [BusinessConfigurationController::class, 'removeBrandAsset'])->where('kind', 'logo|cover')->name('branding.destroy');
                Route::get('/photos', [BusinessPhotoController::class, 'index'])->name('photos.index');
                Route::post('/photos', [BusinessPhotoController::class, 'store'])->middleware('throttle:10,1')->name('photos.store');
                Route::put('/photos/{photo}', [BusinessPhotoController::class, 'update'])->name('photos.update');
                Route::delete('/photos/{photo}', [BusinessPhotoController::class, 'destroy'])->name('photos.destroy');
                Route::get('/photos/{photo}/image', [BusinessPhotoController::class, 'media'])->name('photos.media');
                Route::patch('/public-booking-policy', [BusinessConfigurationController::class, 'updatePublicBookingPolicy'])->name('public-booking-policy.update');
                Route::put('/locations/{location}/hours', [BusinessConfigurationController::class, 'saveHours'])->name('locations.hours.update');
                Route::post('/locations/{location}/exceptions', [BusinessConfigurationController::class, 'storeLocationException'])->name('locations.exceptions.store');
                Route::post('/locations/{location}/resources', [BusinessConfigurationController::class, 'storeResource'])->name('locations.resources.store');
                Route::post('/first-bookable-path', [BusinessConfigurationController::class, 'createFirstBookablePath'])->name('first-bookable-path.store');
                Route::post('/services', [BusinessConfigurationController::class, 'storeService'])->name('services.store');
                Route::put('/staff/{staffProfile}/availability', [BusinessConfigurationController::class, 'saveStaffAvailability'])->name('staff.availability.update');
                Route::post('/imports/preview', [BusinessConfigurationController::class, 'previewImport'])->name('imports.preview');
                Route::get('/imports/templates/{entityType}', [BusinessConfigurationController::class, 'importTemplate'])->where('entityType', 'clients|staff|services|products')->name('imports.template');
                Route::post('/imports/{configurationImport}/commit', [BusinessConfigurationController::class, 'commitImport'])->name('imports.commit');
                Route::post('/change-previews/{subjectType}/{subjectId}', [BusinessConfigurationController::class, 'previewChange'])->where('subjectType', 'location|staff|resource')->name('change-previews.store');
                Route::get('/booking-preview', [BookingPreviewController::class, 'show'])->name('booking-preview');
                Route::get('/booking-preview/media/{kind}', [BookingPreviewController::class, 'media'])->where('kind', 'logo|cover')->name('booking-preview.media');
                Route::get('/booking-preview/staff/{staffProfile}/photo/{version}', [StaffPhotoController::class, 'preview'])->where('version', '[a-f0-9]{24}')->name('booking-preview.staff-photo');
                Route::post('/preview', [BusinessConfigurationController::class, 'preview'])->name('preview');
                Route::post('/publish', [BusinessConfigurationController::class, 'publish'])->name('publish');
            });

            Route::prefix('billing')->name('business.billing.')->group(function (): void {
                Route::get('/', [BusinessBillingController::class, 'show'])->middleware('workspace.feature:subscription-billing')->name('show');
                Route::get('/appsumo/export', AppSumoRecordsExportController::class)
                    ->middleware('throttle:3,1,appsumo-export:')->name('appsumo.export');
                Route::post('/appsumo/keep-location', AppSumoKeepLocationController::class)
                    ->middleware('throttle:6,1,appsumo-location:')->name('appsumo.keep-location');
                Route::post('/capacity/review', [CapacityBillingController::class, 'review'])->middleware('throttle:billing-capacity-review')->name('capacity.review');
                Route::post('/capacity/confirm', [CapacityBillingController::class, 'confirm'])->middleware('throttle:billing-capacity-confirm')->name('capacity.confirm');
                Route::post('/capacity/restart', [CapacityBillingController::class, 'restart'])->middleware('throttle:billing-capacity-restart')->name('capacity.restart');
                Route::post('/capacity/status', [CapacityBillingController::class, 'status'])->middleware('throttle:billing-capacity-status')->name('capacity.status');
                Route::post('/sms/topup', [CapacityBillingController::class, 'topup'])->middleware('throttle:5,1')->name('sms.topup');
                Route::post('/sms/status', [CapacityBillingController::class, 'topupStatus'])->middleware('throttle:6,1')->name('sms.status');
                Route::get('/checkout', [BusinessBillingController::class, 'checkoutForm'])->name('checkout.form');
                Route::post('/checkout/session', [BusinessBillingController::class, 'checkout'])
                    ->middleware('throttle:5,1')
                    ->name('checkout');
                Route::post('/checkout/status', [BusinessBillingController::class, 'checkoutStatus'])
                    ->middleware('throttle:30,1')
                    ->name('checkout.status');
                Route::post('/plan-change', [BusinessBillingController::class, 'changePlan'])->name('plan-change');
                Route::post('/plan-change/status', [BusinessBillingController::class, 'planChangeStatus'])
                    ->middleware('throttle:30,1')
                    ->name('plan-change.status');
                Route::post('/cancel', [BusinessBillingController::class, 'cancel'])->name('cancel');
                Route::post('/reactivate', [BusinessBillingController::class, 'reactivate'])->name('reactivate');
                Route::get('/portal', [BusinessBillingController::class, 'portal'])->name('portal');
                Route::post('/refresh', [BusinessBillingController::class, 'refreshBilling'])->middleware('throttle:4,1')->name('refresh');
                Route::get('/invoices/{invoice}', [BusinessBillingController::class, 'invoice'])->name('invoices.show');
            });
        });

    Route::middleware('throttle:6,1')->where(['token' => '[A-Za-z0-9]{64}'])->group(function (): void {
        Route::post('/staff-invitations/{token}/accept', [StaffInvitationController::class, 'accept'])
            ->name('staff-invitations.accept');
    });

    Route::middleware('platform.access')->prefix('platform')->name('platform.')->group(function () use ($platformModules) {
        Route::get('/', [PlatformOperationsController::class, 'overview'])->name('overview');
        Route::get('/businesses', [PlatformOperationsController::class, 'businesses'])->name('businesses.index');
        Route::get('/businesses/{business:public_id}', [PlatformOperationsController::class, 'business'])->name('businesses.show');
        Route::post('/businesses/{business:public_id}/status', [PlatformOperationsController::class, 'status'])->name('businesses.status');
        Route::post('/businesses/{business:public_id}/trial-extension', [PlatformOperationsController::class, 'extendTrial'])->name('businesses.trial-extension');
        Route::post('/businesses/{business:public_id}/plan-change', [PlatformOperationsController::class, 'changePlan'])->name('businesses.plan-change');
        Route::post('/businesses/{business:public_id}/coupon', [PlatformOperationsController::class, 'applyCoupon'])->name('businesses.coupon');
        Route::post('/businesses/{business:public_id}/exports', [PlatformOperationsController::class, 'initiateExport'])->name('businesses.exports');
        Route::post('/businesses/{business:public_id}/resend-verification', [PlatformOperationsController::class, 'resendVerification'])->name('businesses.resend-verification');
        Route::post('/businesses/{business:public_id}/invitations/{staffInvitation:public_id}/resend', [PlatformOperationsController::class, 'resendInvitation'])->name('businesses.invitations.resend');
        Route::post('/businesses/{business:public_id}/notes', [PlatformOperationsController::class, 'note'])->name('businesses.notes');
        Route::post('/businesses/{business:public_id}/billing/cancel', [PlatformBillingSupportController::class, 'cancel'])
            ->name('businesses.billing.cancel');
        Route::get('/failures', [PlatformOperationsController::class, 'failures'])->name('failures.index');
        Route::post('/failures/{type}/{id}/replay', [PlatformOperationsController::class, 'replay'])->whereNumber('id')->name('failures.replay');
        Route::get('/health', [PlatformOperationsController::class, 'health'])->name('health');
        Route::get('/feature-flags', [PlatformOperationsController::class, 'flags'])->name('feature-flags.index');
        Route::post('/feature-flags', [PlatformOperationsController::class, 'setFlag'])->name('feature-flags.store');
        Route::post('/notices', [PlatformOperationsController::class, 'publishNotice'])->name('notices.store');
        Route::get('/alerts', [PlatformOperationsController::class, 'alerts'])->name('alerts.index');
        Route::get('/marketplace/reports', [\App\Http\Controllers\Marketplace\ModerationController::class, 'index'])->name('marketplace.reports');
        Route::patch('/marketplace/reports/{reference}', [\App\Http\Controllers\Marketplace\ModerationController::class, 'update'])->name('marketplace.reports.update');
        Route::get('/audit-events', [PlatformOperationsController::class, 'auditEvents'])->name('audit-events.index');

        Route::get('/support-access', [SupportAccessController::class, 'index'])->name('support-access.index');
        Route::post('/businesses/{business:public_id}/support-access', [SupportAccessController::class, 'store'])->name('support-access.store');
        Route::post('/support-access/{grant:public_id}/enter', [SupportAccessController::class, 'enter'])->name('support-access.enter');
        Route::post('/support-access/{grant:public_id}/revoke', [SupportAccessController::class, 'revoke'])->name('support-access.revoke');
        Route::post('/support-sessions/{supportSession:public_id}/leave', [SupportAccessController::class, 'leave'])->name('support-access.leave');
        Route::get('/support/businesses/{business:public_id}', [SupportAccessController::class, 'business'])->name('support.businesses.show');
        Route::get('/support/businesses/{business:public_id}/failures', [SupportAccessController::class, 'failures'])->name('support.businesses.failures');
        Route::post('/support/businesses/{business:public_id}/failures/{type}/{id}/replay', [SupportAccessController::class, 'replay'])->whereNumber('id')->name('support.businesses.failures.replay');

        Route::get('/{module}', function (string $module) use ($platformModules) {
            abort_unless(isset($platformModules[$module]), 404);

            return Inertia::render('Platform/ModulePlaceholder', [
                'module' => $platformModules[$module],
            ]);
        })->where('module', implode('|', array_keys($platformModules)))->name('module');
    });
    Route::get('/invoices/{invoice}/download', DownloadInvoiceController::class)->name('invoices.download');

    // Roadmap authenticated routes
    Route::post('/roadmap', fn () => abort(410))->name('roadmap.store');
    Route::post('/roadmap/{roadmap}/vote', fn () => abort(410))->name('roadmap.vote');

});
