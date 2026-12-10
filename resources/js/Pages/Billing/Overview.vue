<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { CreditCardIcon, ArrowDownTrayIcon, ArrowTopRightOnSquareIcon, ExclamationCircleIcon, DocumentTextIcon } from '@heroicons/vue/24/outline';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppButton from '@/Components/Product/AppButton.vue';
import AppNotice from '@/Components/Product/AppNotice.vue';
import { markBillingDeparture, consumeBillingDeparture } from '@/Support/billingRecovery';
import AppDialog from '@/Components/Product/AppDialog.vue';
import AppSelect from '@/Components/Product/AppSelect.vue';
import CapacityBillingPanel from '@/Components/Billing/CapacityBillingPanel.vue';
import PageHeader from '@/Components/Product/PageHeader.vue';
import { billingMoney, billingDate, billingLabels, subscriptionStatus, invoiceStatus, limitState, cardExpiryState } from '@/Support/billingWorkspace';
import '../../../css/billing.css';

const props = defineProps({ signupSelection: Object, capacityPricing: Object, billingCountry: String, capacityRequest: Object, smsCredits: Number, smsPacks: Array, smsPurchase: Object, businessLabel: String, subscription: Object, lifetime: Object, trial: Object, entitlements: Object, invoices: Object, usage: Object, attention: Array, billingTimeZone: String, billingLocale: String, exportAvailable: Boolean, checkoutStatus: String, checkoutAttempt: Object, checkoutReturn: Object, pendingChange: Object, billingReadiness: Object, planChangeStatus: String, planChangeTargetPriceId: Number, portalReturned: Boolean });
const page = usePage();
const tabs = ['Overview', 'Plan', 'Invoices'];
const initialSection = new URLSearchParams(page.url.split('?')[1] || '').get('section');
const section = ref(tabs.map(item => item.toLowerCase()).includes(initialSection) ? initialSection : props.checkoutReturn || props.capacityRequest?.status === 'submitted' ? 'plan' : 'overview');
function selectSection(value) { section.value = value; const link = new URL(window.location.href); link.searchParams.set('section', value); window.history.replaceState(window.history.state, '', link); }
function tabKey(event, index) { const key = event.key; if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(key)) return; event.preventDefault(); const next = key === 'Home' ? 0 : key === 'End' ? tabs.length - 1 : (index + (key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length; selectSection(tabs[next].toLowerCase()); document.getElementById(`billing-tab-${section.value}`)?.focus(); }
const invoicePage = link => { if (!link) return undefined; const value = new URL(link, window.location.origin); value.searchParams.set('section', 'invoices'); return value.toString(); };
const hasCapacityPricing = computed(() => Boolean(props.capacityPricing?.markets?.length));
const checkoutAvailable = computed(() => Boolean(props.capacityPricing?.available && props.billingReadiness?.checkout_ready));
const supportUrl = computed(() => page.props.brand?.support_email ? `mailto:${page.props.brand.support_email}?subject=${encodeURIComponent('Subscription options help')}&body=${encodeURIComponent(`Business reference: ${page.props.tenant.public_id}`)}` : null);
const recurringTotal = computed(() => props.subscription.capacity?.total_minor ?? props.subscription.price?.amount_minor);
const busy = ref('');
const error = ref(page.props.errors?.billing || '');
const notice = ref('');
const cancelDialog = ref(null);
const locationDialog = ref(null);
const keptLocation = ref('');
const locationError = ref('');
const locationNeedsRefresh = ref(false);
const invoiceDialog = ref(null);
const selectedInvoice = ref(null);
const invoiceLoading = ref(false);
const invoiceError = ref('');
const cancellationReason = ref('');
const recovery = ref(!props.capacityRequest && !props.checkoutReturn && (['pending', 'processing'].includes(props.checkoutAttempt?.status) || (props.planChangeStatus === 'success' && props.planChangeTargetPriceId)) ? 'checking' : '');
const controller = new AbortController();
let mounted = true;
let invoiceRequest = 0;
let timer;
const money = (minor, currency) => billingMoney(minor, currency, props.billingLocale);
const date = value => billingDate(value, props.billingTimeZone, props.billingLocale);
const name = plan => plan?.name?.replace(/^ClipperDesk\s+/i, '') || 'Your plan';
const unit = value => value === 'annual' ? 'year' : 'month';
const isTrial = computed(() => props.subscription.status === 'trialing');
const ended = computed(() => ['terminated', 'canceled'].includes(props.subscription.status));
const soloInUse = computed(() => props.lifetime?.in_use);
const supportForLicense = computed(() => page.props.brand?.support_email && props.lifetime?.reference
    ? `mailto:${page.props.brand.support_email}?subject=${encodeURIComponent('Solo Lifetime help')}&body=${encodeURIComponent('AppSumo reference: ' + props.lifetime.reference)}`
    : null);
const needsAttention = computed(() => ['past_due', 'grace'].includes(props.subscription.status) || props.attention?.length || (props.subscription.status === 'restricted' && props.subscription.has_provider_subscription));
const limits = computed(() => ['staff.max', 'locations.max', 'messaging.monthly_allowance'].map(key => ({ key, label: billingLabels[key], used: props.usage?.[key] ?? 0, limit: props.entitlements?.[key], state: limitState(props.usage?.[key] ?? 0, props.entitlements?.[key]) })));
const nextLabel = computed(() => isTrial.value ? 'Trial ends' : ended.value ? 'Access ended' : props.subscription.cancel_at ? 'Access until' : 'Next renewal');
const nextDate = computed(() => isTrial.value ? props.trial.ends_at : ended.value ? props.subscription.ended_at : props.subscription.cancel_at || props.subscription.current_period_ends_at);
const cardLabel = computed(() => props.subscription.payment_method_last_four ? `${props.subscription.payment_method_type || 'Card'} •••• ${props.subscription.payment_method_last_four}` : props.subscription.has_billing_account ? 'Payment & billing' : 'No payment method added');
const expiry = computed(() => cardExpiryState(props.subscription.payment_method_expiry_month,props.subscription.payment_method_expiry_year));
const url = (routeName, extra = {}) => route(routeName, { business: page.props.tenant.public_id, ...extra });
async function keepSoloLocation() {
    if (busy.value || !keptLocation.value || locationNeedsRefresh.value) return;
    busy.value = 'location';
    locationError.value = '';
    try {
        const { data } = await axios.post(url('business.billing.appsumo.keep-location'), { location: keptLocation.value }, { signal: controller.signal });
        locationDialog.value?.close();
        notice.value = data.message || 'Your Solo location is saved.';
        router.reload({ preserveScroll: true });
    } catch (problem) {
        const validation = problem.response?.data?.errors?.location?.[0];
        locationNeedsRefresh.value = !validation;
        locationError.value = validation || 'We couldn’t check whether your location was saved. Reload Billing to see your current locations.';
    } finally {
        busy.value = '';
    }
}
const refresh = () => router.reload({ preserveScroll: true });
async function subscriptionAction(kind) {
    if (busy.value) return;
    busy.value = kind; error.value = '';
    try {
        await axios.post(url(`business.billing.${kind}`), { reason: cancellationReason.value || null, version: props.subscription.version }, { signal: controller.signal });
        cancelDialog.value?.close();
        notice.value = kind === 'cancel' ? 'Cancellation scheduled. Your paid access continues until the date shown below.' : 'Your subscription will continue renewing.';
        refresh();
    } catch (exception) {
        if (!axios.isCancel(exception)) error.value = exception.response?.data?.message || 'We could not confirm this request. Refresh billing to check its status before trying again.';
    } finally { busy.value = ''; }
}
async function openInvoice(invoice) {
    const request = ++invoiceRequest;
    selectedInvoice.value = invoice; invoiceLoading.value = true; invoiceError.value = ''; invoiceDialog.value?.open();
    try {
        const response = await axios.get(url('business.billing.invoices.show', { invoice: invoice.public_id }), { signal: controller.signal });
        if (request === invoiceRequest) selectedInvoice.value = response.data;
    } catch (exception) {
        if (request === invoiceRequest && !axios.isCancel(exception)) invoiceError.value = 'Invoice details could not be loaded. Close and reopen to try again.';
    } finally { if (request === invoiceRequest) invoiceLoading.value = false; }
}
async function reconcile() {
    if (recovery.value !== 'checking') return;
    const checkout = ['pending', 'processing'].includes(props.checkoutAttempt?.status);
    for (let attempt = 0; attempt < 8 && mounted; attempt++) {
        try {
            const response = await axios.post(url(checkout ? 'business.billing.checkout.status' : 'business.billing.plan-change.status'), checkout ? { attempt_id: props.checkoutAttempt.attempt_id } : { price_id: props.planChangeTargetPriceId }, { signal: controller.signal });
            if (['confirmed', 'scheduled'].includes(response.data.status)) {
                recovery.value = 'confirmed';
                notice.value = response.data.status === 'scheduled' ? `Your updated subscription starts on ${date(response.data.effective_at)}.` : 'Your subscription is active.';
                router.visit(url('business.billing.show'), { preserveScroll: true });
                return;
            }
            if (['failed', 'expired', 'superseded'].includes(response.data.status)) { recovery.value = 'closed'; return; }
        } catch (exception) {
            if (axios.isCancel(exception)) return;
            if (exception.response && exception.response.status !== 202 && exception.response.status !== 503 && exception.response.status !== 429) break;
        }
        await new Promise(resolve => { timer = window.setTimeout(resolve, 2000); });
    }
    if (mounted) recovery.value = 'pending';
}
async function manageBilling() {
    if (busy.value) return;
    busy.value = 'portal'; error.value = '';
    try {
        const response = await axios.get(url('business.billing.portal'), { signal: controller.signal });
        markBillingDeparture(page.props.tenant.public_id);
        window.location.assign(response.data.url);
    } catch (exception) {
        if (!axios.isCancel(exception)) error.value = exception.response?.data?.message && exception.response.data.message !== 'Server Error'
            ? exception.response.data.message : 'Payment details could not be opened. Please try again shortly.';
    } finally { busy.value = ''; }
}
async function refreshAccount() {
    if (busy.value || !props.billingReadiness.secret_configured) return;
    busy.value = 'refresh'; error.value = '';
    try { await axios.post(url('business.billing.refresh'), {}, { signal: controller.signal }); refresh(); }
    catch (exception) { if (!axios.isCancel(exception)) error.value = exception.response?.data?.message || 'We couldn’t refresh your billing details. Please try again shortly.'; }
    finally { busy.value = ''; }
}
function restoreReturnedPage(event = {}) {
    if (consumeBillingDeparture(page.props.tenant.public_id) && !props.checkoutReturn) { busy.value = ''; window.location.reload(); return true; }
    if (event.persisted) { busy.value = ''; refresh(); return true; }
    return false;
}
onMounted(() => { window.addEventListener('pageshow', restoreReturnedPage); window.addEventListener('popstate', restoreReturnedPage); if (!restoreReturnedPage()) reconcile(); if (props.portalReturned) refreshAccount(); });
onUnmounted(() => { window.removeEventListener('pageshow', restoreReturnedPage); window.removeEventListener('popstate', restoreReturnedPage); mounted = false; controller.abort(); window.clearTimeout(timer); });
</script>

<template>
    <AppLayout title="Subscription & billing" :business-label="businessLabel">
        <div class="billing-workspace billing-refined">
            <PageHeader title="Subscription & billing" description="Manage your plan and payments." />
            <nav class="billing-nav" role="tablist" aria-label="Billing sections"><button v-for="(tab, index) in tabs" :key="tab" :id="`billing-tab-${tab.toLowerCase()}`" role="tab" :aria-selected="section === tab.toLowerCase()" :aria-controls="`billing-panel-${tab.toLowerCase()}`" :tabindex="section === tab.toLowerCase() ? 0 : -1" @click="selectSection(tab.toLowerCase())" @keydown="tabKey($event, index)">{{ tab }}</button></nav>
            <AppNotice v-if="notice" class="mb-5" tone="success" title="Your billing is up to date" :description="notice" />
            <AppNotice v-if="error" class="mb-5" tone="warning" title="We couldn’t complete that step" :description="error" urgent />
            <p v-if="recovery === 'checking'" class="billing-alert" role="status">Checking your payment… Please wait before trying to pay again.</p>
            <AppNotice v-if="recovery === 'pending'" tone="warning" title="Your payment result is delayed" description="Check billing status before trying to pay again."><template #actions><AppButton variant="secondary" @click="refresh">Check billing status</AppButton></template></AppNotice>
            <AppNotice v-if="recovery === 'closed'" title="This checkout has ended" description="Review your subscription before starting another checkout." />


            <div id="billing-panel-overview" v-show="section === 'overview'" role="tabpanel" aria-labelledby="billing-tab-overview" tabindex="0" class="billing-overview-stack">
                <section v-if="soloInUse" class="billing-summary billing-current" aria-labelledby="current-plan-title">
                    <div class="billing-current-main">
                        <div><p class="billing-eyebrow">Current plan</p><h2 id="current-plan-title">Solo Lifetime</h2></div>
                        <span class="billing-status success">Active</span>
                    </div>
                    <p class="billing-current-copy">Your AppSumo purchase covers one location and one bookable professional. There is no renewal charge.</p>
                    <p class="billing-subtext">{{ lifetime.monthly_email_limit.toLocaleString(billingLocale) }} client emails per month. Text messages are not included.</p>
                    <p class="billing-meta">Support reference {{ lifetime.reference }}</p>
                    <div class="billing-summary-actions"><div>
                        <AppButton @click="selectSection('plan')">See paid options</AppButton>
                        <a v-if="supportForLicense" :href="supportForLicense" class="cd-app-button inline-flex items-center justify-center border border-[var(--border-default)] bg-[var(--surface-raised)] text-sm font-semibold text-[var(--text-strong)] hover:bg-[var(--surface-subtle)]">Contact support</a>
                    </div></div>
                </section>
                <section v-else-if="lifetime && !lifetime.valid && subscription.status === 'restricted'" class="billing-summary billing-current" aria-labelledby="current-plan-title">
                    <div class="billing-current-main">
                        <h2 id="current-plan-title">Solo Lifetime</h2>
                        <span class="billing-status neutral">Refunded</span>
                    </div>
                    <p class="billing-meta">Support reference {{ lifetime.reference }}</p>
                    <div class="billing-summary-actions"><div><AppButton @click="selectSection('plan')">See paid options</AppButton></div></div>
                </section>
                <section v-else class="billing-summary billing-current" aria-labelledby="current-plan-title">
                    <div class="billing-current-main"><div><p class="billing-eyebrow">{{ 'Current subscription' }}</p><h2 id="current-plan-title">{{ isTrial ? 'Your ClipperDesk trial' : name(subscription.plan) }}</h2></div><span class="billing-status" :class="needsAttention ? 'warning' : ended ? 'neutral' : 'success'">{{ subscriptionStatus(subscription) }}</span></div>
                    <p v-if="isTrial" class="billing-current-copy">Make ClipperDesk part of your everyday. Your free trial runs until <strong>{{ date(trial.ends_at) }}</strong>. Choose a subscription when you’re ready.</p>
                    <div v-else-if="recurringTotal != null" class="billing-price"><strong>{{ money(recurringTotal, subscription.capacity?.currency || subscription.price?.currency) }}</strong><span>/ {{ unit(subscription.billing_interval) }} · {{ subscription.capacity?.currency || subscription.price?.currency }} before tax</span></div>
                    <p v-if="!isTrial" class="billing-current-copy">{{ nextLabel }} <strong>{{ date(nextDate) }}</strong><span v-if="subscription.capacity"> · {{ subscription.capacity.locations }} {{ subscription.capacity.locations === 1 ? 'location' : 'locations' }} · {{ subscription.capacity.staff }} bookable staff</span></p>
                    <p v-if="subscription.status === 'restricted' && !subscription.has_provider_subscription" class="billing-subtext">Choose a subscription to resume changes. Your existing records remain readable.</p>
                    <p v-if="lifetime?.valid" class="billing-subtext">Your Solo Lifetime license stays available if your paid subscription ends.</p>
                    <p v-if="subscription.cancel_at" class="billing-subtext">Renewal stops at the end of your paid term. Outstanding invoices still require payment.</p>
                    <div v-if="needsAttention" class="billing-attention" role="status"><ExclamationCircleIcon aria-hidden="true"/><div><strong>Payment needs attention</strong><p v-for="item in attention" :key="item.currency">{{ money(item.amount_minor, item.currency) }} outstanding<span v-if="item.next_retry_at"> · Next retry {{ date(item.next_retry_at) }}</span>.</p><p v-if="subscription.grace_ends_at">Resolve payment by {{ date(subscription.grace_ends_at) }} to keep your account active.</p></div></div>
                    <p v-if="pendingChange" class="billing-alert">{{ pendingChange.plan_name }} starts {{ date(pendingChange.effective_at) }}.</p>
                    <p v-if="subscription.customer_balance_minor < 0 && subscription.balance_currency" class="billing-credit">Billing credit: <strong>{{ money(-subscription.customer_balance_minor, subscription.balance_currency) }}</strong></p>
                    <div class="billing-summary-actions"><div><AppButton @click="selectSection('plan')">{{ isTrial || ended || !subscription.has_provider_subscription ? 'Choose subscription' : 'Change subscription' }}</AppButton><AppButton v-if="needsAttention && subscription.has_billing_account" @click="manageBilling" variant="secondary" :disabled="Boolean(busy) || !billingReadiness.secret_configured">Resolve payment</AppButton><span v-if="isTrial" class="billing-meta">No automatic charge during your trial</span></div><AppButton v-if="subscription.status === 'cancel_scheduled'" variant="secondary" :disabled="Boolean(busy) || !billingReadiness.secret_configured" @click="subscriptionAction('reactivate')">Keep subscription</AppButton><AppButton v-else-if="subscription.status === 'active' && subscription.has_provider_subscription" variant="quiet" :disabled="Boolean(busy) || recovery === 'checking'" @click="error = ''; cancelDialog?.open()">Cancel subscription</AppButton></div>
                </section>
                <section v-if="lifetime?.locations_to_review?.length" class="billing-panel grid gap-3.5 p-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center" aria-labelledby="solo-location-title">
                    <div class="billing-payment-info">
                        <h2 id="solo-location-title">Choose your Solo location</h2>
                        <p>Keep one location open for new bookings. We’ll keep the records for your other locations.</p>
                    </div>
                    <AppButton variant="secondary" @click="locationError = ''; locationDialog?.open()">Choose location</AppButton>
                </section>
                <section v-if="lifetime?.export_url" class="billing-panel grid gap-3.5 p-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center" aria-labelledby="solo-export-title">
                    <div class="billing-payment-info">
                        <h2 id="solo-export-title">Download business records</h2>
                        <p>Includes locations, services, clients, notes you can access, and appointments in a JSON file.</p>
                        <p v-if="lifetime.export_until">Download available through {{ date(lifetime.export_until) }}.</p>
                    </div>
                    <a :href="lifetime.export_url" class="cd-app-button inline-flex items-center justify-center border border-[var(--border-default)] bg-[var(--surface-raised)] text-sm font-semibold text-[var(--text-strong)] hover:bg-[var(--surface-subtle)]">Download records</a>
                </section>
                <section v-if="!lifetime || lifetime.valid || subscription.capacity" class="billing-panel" aria-labelledby="usage-title"><header class="billing-section-heading"><div><h2 id="usage-title">Your usage</h2></div><button v-if="!soloInUse" class="billing-link" @click="selectSection('plan')">Change subscription</button></header><div class="billing-metrics"><div v-for="item in limits" :key="item.key" class="billing-usage-item"><div><span>{{ item.key === 'messaging.monthly_allowance' ? 'Text credits' : (subscription.capacity || soloInUse) && item.key === 'staff.max' ? 'Bookable staff' : item.label }}</span></div><strong v-if="item.limit !== 0">{{ item.used.toLocaleString(billingLocale) }}<span v-if="typeof item.limit === 'number'"> / {{ item.limit.toLocaleString(billingLocale) }}</span></strong><strong v-else class="billing-not-included">Not included</strong><progress v-if="typeof item.limit === 'number' && item.limit > 0" :value="Math.min(item.used, item.limit)" :max="item.limit" :aria-label="`${item.label}: ${item.used} of ${item.limit}`" :class="{ over: item.state === 'over' }"/><p v-if="item.state === 'over' && item.limit > 0" class="billing-warning">You’re above your subscription limit. Review your subscription.</p><p v-else-if="item.key === 'messaging.monthly_allowance' && subscription.capacity">Resets monthly<span v-if="smsCredits"> · {{ smsCredits }} extra credits available</span></p></div></div></section>
                <section v-if="subscription.has_billing_account" class="billing-panel billing-payment-row"><div class="billing-payment-icon"><CreditCardIcon aria-hidden="true"/></div><div class="billing-payment-info"><h2>{{ cardLabel }}</h2><p v-if="subscription.payment_method_expiry_month">Expires {{ String(subscription.payment_method_expiry_month).padStart(2, '0') }}/{{ subscription.payment_method_expiry_year }}<span v-if="expiry"> · {{ expiry === 'expired' ? 'Card expired' : 'Expires soon' }}</span></p><p v-if="subscription.billing_email">{{ subscription.billing_email }}</p></div><AppButton variant="secondary" @click="manageBilling" :disabled="Boolean(busy) || !billingReadiness.secret_configured">Manage billing<ArrowTopRightOnSquareIcon class="size-4" aria-hidden="true"/></AppButton></section>
                <div v-if="invoices.total" class="billing-recent"><span>{{ invoices.total }} {{ invoices.total === 1 ? 'invoice' : 'invoices' }}</span><button class="billing-link" @click="selectSection('invoices')">View invoices →</button></div>
            </div>
            <div id="billing-panel-plan" v-show="section === 'plan'" role="tabpanel" aria-labelledby="billing-tab-plan" tabindex="0">
                <AppNotice v-if="hasCapacityPricing && !checkoutAvailable && !capacityRequest" class="mb-5" title="Subscription checkout is not ready yet" description="You can compare costs below. Contact our team for help completing your subscription."><template v-if="supportUrl" #actions><a class="cd-app-button inline-flex items-center justify-center border border-[var(--border-default)] bg-[var(--surface-raised)] text-sm font-semibold text-[var(--text-strong)] hover:bg-[var(--surface-subtle)]" :href="supportUrl">Contact support</a></template></AppNotice>
                <CapacityBillingPanel v-if="hasCapacityPricing || subscription.capacity || capacityRequest" :catalog="capacityPricing" :country="billingCountry" :initial-selection="!subscription.has_provider_subscription && signupSelection?.selected_plan_code === 'capacity' ? signupSelection : null" :current="subscription.capacity" :usage="usage" :business-id="page.props.tenant.public_id" :request="capacityRequest" :checkout-return="checkoutReturn" :credits="smsCredits" :packs="smsPacks" :purchase="smsPurchase" :ready="billingReadiness.checkout_ready" :has-provider="subscription.has_provider_subscription" :time-zone="billingTimeZone" :checkout-context="lifetime?.valid ? 'lifetime' : isTrial ? 'trial' : null"/>
                <AppNotice v-else title="Subscription options are temporarily unavailable" description="Contact our team for help choosing your subscription."><template v-if="supportUrl" #actions><a class="cd-app-button inline-flex items-center justify-center border border-[var(--border-default)] bg-[var(--surface-raised)] text-sm font-semibold text-[var(--text-strong)] hover:bg-[var(--surface-subtle)]" :href="supportUrl">Contact support</a></template></AppNotice>
            </div>
                <section id="billing-panel-invoices" v-show="section === 'invoices'" role="tabpanel" aria-labelledby="billing-tab-invoices" tabindex="0" class="billing-panel"><header class="billing-section-heading"><div><h2 id="billing-history-title">Invoices</h2><p>Invoices for your ClipperDesk subscription.</p></div><span class="billing-meta">{{ invoices.total }} {{ invoices.total === 1 ? 'invoice' : 'invoices' }}</span></header>
                    <template v-if="invoices.data?.length"><table class="billing-invoice-table"><caption class="sr-only">ClipperDesk subscription invoices, page {{ invoices.current_page }}</caption><thead><tr><th scope="col">Invoice / issued</th><th scope="col">Status</th><th scope="col" class="amount">Total</th><th scope="col"><span class="sr-only">Documents</span></th></tr></thead><tbody><tr v-for="invoice in invoices.data" :key="invoice.public_id"><td><button class="billing-invoice-name" @click="openInvoice(invoice)">{{ invoice.number || 'Subscription invoice' }}</button><span class="billing-invoice-date">{{ date(invoice.issued_at) }}</span></td><td><span class="billing-status" :class="invoice.status === 'paid' ? 'success' : invoice.status === 'open' || invoice.status === 'uncollectible' ? 'warning' : 'neutral'">{{ invoiceStatus(invoice) }}</span></td><td class="amount">{{ money(invoice.total_minor, invoice.currency) }}<small>{{ invoice.currency }}</small></td><td class="billing-documents"><a v-if="invoice.pdf_url" :href="invoice.pdf_url" target="_blank" rel="noopener noreferrer" :aria-label="`Download invoice ${invoice.number || ''} (opens in a new tab)`"><ArrowDownTrayIcon aria-hidden="true"/></a><a v-else-if="invoice.hosted_url" :href="invoice.hosted_url" target="_blank" rel="noopener noreferrer" :aria-label="`View invoice ${invoice.number || ''} securely (opens in a new tab)`"><ArrowTopRightOnSquareIcon aria-hidden="true"/></a><button v-else @click="openInvoice(invoice)" :aria-label="`View details for invoice ${invoice.number || ''}`"><DocumentTextIcon aria-hidden="true"/></button></td></tr></tbody></table>
                    <footer class="billing-pagination" v-if="invoices.last_page > 1"><span>{{ invoices.from }}–{{ invoices.to }} of {{ invoices.total }}</span><div><AppButton variant="secondary" :href="invoicePage(invoices.prev_page_url)" :disabled="!invoices.prev_page_url" preserve-scroll>Previous</AppButton><AppButton variant="secondary" :href="invoicePage(invoices.next_page_url)" :disabled="!invoices.next_page_url" preserve-scroll>Next</AppButton></div></footer></template>
                    <div v-else class="billing-empty"><DocumentTextIcon aria-hidden="true"/><div><h3>No subscription invoices yet</h3><p v-if="lifetime">Find the purchase receipt in your AppSumo account.</p><p v-else>Your subscription invoices will appear here once issued.</p></div></div>
                </section>
            <AppDialog id="billing-cancel" ref="cancelDialog" title="Cancel subscription" :description="`Your ${name(subscription.plan)} plan remains active until ${date(subscription.current_period_ends_at)}. Renewal charges stop after that date. Existing unpaid invoices still need to be paid.`" :confirm-label="busy ? 'Confirming cancellation…' : 'Cancel at renewal'" cancel-label="Keep subscription" :confirm-disabled="Boolean(busy) || !billingReadiness.secret_configured" :close-on-confirm="false" :can-close="()=>!busy" destructive @confirm="subscriptionAction('cancel')"><p v-if="lifetime?.valid" class="billing-subtext">At the end of the paid term, you’ll return to Solo Lifetime. Keep one active location and one bookable professional to continue taking new bookings. Your existing appointments and records stay available.</p>
                <p v-else class="billing-subtext">Your business records are kept. You can undo cancellation before the end date. After that, you’ll need a new subscription to resume paid features.</p><label class="billing-reason">Reason <span>(optional)</span><AppSelect v-model="cancellationReason" class="cd-input"><option value="">Prefer not to say</option><option>Too expensive</option><option>No longer needed</option><option>Missing a feature</option><option>Closing the business</option><option>Other</option></AppSelect></label><AppNotice v-if="error" class="mb-5" tone="warning" title="We couldn’t complete that step" :description="error" urgent /></AppDialog>
            <AppDialog id="billing-invoice" ref="invoiceDialog" :title="selectedInvoice?.number || 'Subscription invoice'" description="Invoice for your ClipperDesk account." @cancel="invoiceRequest++"><div v-if="invoiceLoading" class="billing-skeleton" role="status">Loading invoice details…</div><AppNotice v-else-if="invoiceError" tone="warning" title="We couldn’t load this invoice" :description="invoiceError" urgent /><div v-else-if="selectedInvoice" class="billing-invoice-detail"><p>{{ date(selectedInvoice.issued_at) }} · {{ invoiceStatus(selectedInvoice) }}</p><ul v-if="selectedInvoice.line_items?.length"><li v-for="(line,i) in selectedInvoice.line_items" :key="i"><span>{{ line.description }}<small v-if="line.period_started_at">{{ date(line.period_started_at*1000) }} – {{ date(line.period_ends_at*1000) }}</small></span><strong>{{ money(line.amount_minor,selectedInvoice.currency) }}</strong></li></ul><dl><div v-for="item in [['Subtotal','subtotal_minor'],['Discount','discount_minor'],['Tax','tax_minor'],['Total','total_minor'],['Amount paid','amount_paid_minor']]" :key="item[1]"><dt>{{ item[0] }}</dt><dd>{{ item[1]==='discount_minor' && selectedInvoice[item[1]]>0 ? '−' : '' }}{{ money(selectedInvoice[item[1]],selectedInvoice.currency) }}</dd></div><div><dt>Remaining</dt><dd>{{ money(selectedInvoice.amount_remaining_minor ?? Math.max(0,selectedInvoice.amount_due_minor-selectedInvoice.amount_paid_minor),selectedInvoice.currency) }}</dd></div></dl><p v-if="selectedInvoice.hosted_url">Open the invoice for the full tax and payment breakdown.</p><p v-else>This invoice isn’t available to download. Contact support for a copy.</p></div><template #footer><AppButton variant="secondary" @click="invoiceRequest++; invoiceDialog?.close()">Close</AppButton><a v-if="selectedInvoice?.pdf_url || selectedInvoice?.hosted_url" :href="selectedInvoice.pdf_url || selectedInvoice.hosted_url" target="_blank" rel="noopener noreferrer" class="billing-link">{{ selectedInvoice.pdf_url ? 'Download PDF' : 'Open invoice' }}</a></template></AppDialog>
            <AppDialog v-if="lifetime?.locations_to_review?.length" id="billing-solo-location" ref="locationDialog" title="Choose your Solo location" description="This location stays active. Other locations stop taking new bookings. Your records are kept." confirm-label="Keep this location" cancel-label="Go back" :confirm-disabled="!keptLocation || Boolean(busy) || locationNeedsRefresh" :close-on-confirm="false" :can-close="()=>!busy" @confirm="keepSoloLocation">
                <label class="billing-reason" for="solo-keep-location">Location to keep</label>
                <AppSelect id="solo-keep-location" v-model="keptLocation" class="cd-input">
                    <option disabled value="">Select a location</option>
                    <option v-for="location in lifetime.locations_to_review" :key="location.public_id" :value="location.public_id">{{ location.name }}</option>
                </AppSelect>
                <AppNotice v-if="locationError" class="mt-4" tone="warning" :title="locationNeedsRefresh ? 'Check your current locations' : 'Your locations are unchanged'" :description="locationError" urgent>
                    <template #actions>
                        <a v-if="locationNeedsRefresh" :href="url('business.billing.show')" class="inline-flex min-h-11 items-center font-semibold underline">Reload Billing</a>
                        <a v-else :href="url('business.calendar')" class="inline-flex min-h-11 items-center font-semibold underline">Open Calendar</a>
                        <a v-if="supportForLicense" :href="supportForLicense" class="inline-flex min-h-11 items-center font-semibold underline">Contact support</a>
                    </template>
                </AppNotice>
            </AppDialog>
        </div>
    </AppLayout>
</template>
