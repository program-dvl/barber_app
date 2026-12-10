<script setup>
import { computed, inject, nextTick, onMounted, onUnmounted, reactive, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import RegistrationTerms from '@/Components/Marketing/RegistrationTerms.vue';
import AuthenticationCard from '@/Components/Profile/AuthenticationCard.vue';
import Checkbox from '@/Components/Profile/Checkbox.vue';
import InputError from '@/Components/Profile/InputError.vue';
import InputLabel from '@/Components/Profile/InputLabel.vue';
import TextInput from '@/Components/Profile/TextInput.vue';
import AppButton from '@/Components/Product/AppButton.vue';
import AppNotice from '@/Components/Product/AppNotice.vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';

const route = inject('route');
const page = usePage();
const props = defineProps({
    mode: { type: String, required: true },
    csrfToken: String,
    email: String,
    delivery: String,
    retryAfter: Number,
    savedCodeAvailable: Boolean,
    activationRef: String,
    activated: Object,
    workspaces: { type: Array, default: () => [] },
});

const form = reactive({
    appsumo_code: '',
    business_name: '',
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    terms: false,
    business: props.workspaces.length === 1 ? props.workspaces[0].publicId : '',
});
const fields = [
    { key: 'business_name', label: 'Business name', autocomplete: 'organization', type: 'text' },
    { key: 'name', label: 'Your full name', autocomplete: 'name', type: 'text' },
    { key: 'email', label: 'Email address', autocomplete: 'username', type: 'email' },
    { key: 'password', label: 'Password', autocomplete: 'new-password', type: 'password' },
    { key: 'password_confirmation', label: 'Confirm password', autocomplete: 'new-password', type: 'password' },
];
const busy = ref(false);
const blocked = ref(false);
const remaining = ref(props.retryAfter ?? 0);
const errors = ref({});
const deliveryErrors = {
    failed: 'Your account is saved. We couldn’t send the verification email. You can request a new email below when the wait ends.',
    unusable: 'This verification link is no longer usable. Your account is saved. Request a new email below to continue.',
};
const failure = ref(deliveryErrors[props.delivery] ?? '');
const reference = ref('');
const sent = ref(props.delivery === 'sent');
const savedCode = ref(props.savedCodeAvailable);
let timer;
const action = computed(() => ({
    verify: 'Resend verification email',
    register: 'Create account and verify email',
    recover: 'Activate Solo Lifetime',
    existing: 'Redeem code',
})[props.mode]);

function cooldown(seconds) {
    clearInterval(timer);
    const deadline = Date.now() + seconds * 1000;
    const tick = () => {
        remaining.value = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
        if (!remaining.value) clearInterval(timer);
    };
    tick();
    if (remaining.value) timer = setInterval(tick, 1000);
}
onMounted(() => cooldown(remaining.value));
onUnmounted(() => clearInterval(timer));

async function submit() {
    if (busy.value || remaining.value || blocked.value) return;

    busy.value = true;
    failure.value = '';
    reference.value = '';
    sent.value = false;
    errors.value = {};
    try {
        const isResend = props.mode === 'verify';
        const { data } = await axios.post(route(isResend ? 'appsumo.resend' : 'appsumo.redeem.store'), isResend ? {} : form);
        if (data.redirect) {
            window.location.assign(data.redirect);
            return;
        }
        sent.value = true;
        cooldown(data.retryAfter ?? 60);
    } catch (exception) {
        const response = exception.response;
        const status = response?.status;
        reference.value = response?.headers?.['x-correlation-id'] || '';
        if (status === 422) {
            errors.value = Object.fromEntries(Object.entries(response.data.errors ?? {}).map(([field, messages]) => [field, messages[0]]));
            if (props.mode === 'recover' && errors.value.appsumo_code) savedCode.value = false;
            await nextTick();
            document.querySelector('#appsumo-redemption [aria-invalid="true"]')?.focus();
        } else if (status === 429 || (props.mode === 'verify' && status === 503)) {
            cooldown(Number(response.headers?.['retry-after']) || 60);
            failure.value = status === 429
                ? 'Please wait before trying again. Your details are still here.'
                : 'Your account is saved. We couldn’t send the email. Request a new email when the wait ends.';
        } else if (status === 419 || status === 401) {
            blocked.value = true;
            failure.value = 'Your session expired. Open this page in another tab and sign in if prompted. Your entries are still on this page.';
        } else if (status === 404 || status === 403 || status >= 500) {
            blocked.value = true;
            failure.value = 'We couldn’t complete this step right now. Your entries are still here. Contact support and include the reference below.';
        } else {
            failure.value = 'We couldn’t connect. Your entries are still here. Check your connection, then try again.';
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <AuthLayout
        title="Redeem your AppSumo purchase"
        heading="Set up your ClipperDesk workspace"
        description="Add your services and hours, then make your booking page available when you’re ready."
    >
        <AuthenticationCard embedded wide>
            <div id="appsumo-redemption" class="space-y-5">
                <template v-if="mode === 'revoked'">
                    <h1 class="cd-page-title">Your Solo Lifetime license has ended</h1>
                    <AppNotice tone="warning" title="This purchase no longer provides lifetime access">
                        <p>Your workspace records are saved. Open Billing to see the access available for {{ activated.business }}.</p>
                        <p>License reference: {{ activated.reference }}</p>
                        <template #actions>
                            <AppButton :href="activated.billingUrl">View Billing</AppButton>
                            <a :href="`mailto:${page.props.brand?.support_email}`" class="inline-flex min-h-11 items-center text-sm font-semibold underline underline-offset-4">Contact support</a>
                        </template>
                    </AppNotice>
                </template>

                <template v-else-if="activated">
                    <h1 class="cd-page-title">Your Solo Lifetime license is active</h1>
                    <AppNotice tone="success" :title="activated.business">
                        <p>License reference: {{ activated.reference }}</p>
                        <template #actions>
                            <AppButton :href="activated.newWorkspace ? activated.setupUrl : activated.billingUrl">
                                {{ activated.newWorkspace ? 'Continue workspace setup' : 'View your plan' }}
                            </AppButton>
                        </template>
                    </AppNotice>
                </template>

                <template v-else>
                    <h1 class="cd-page-title">{{ mode === 'verify' ? 'Verify your email' : 'Redeem your AppSumo code' }}</h1>
                    <p v-if="mode === 'verify'" class="break-words text-sm leading-6 text-[var(--text-muted)]">
                        Open the link sent to <strong>{{ email }}</strong> to continue.
                    </p>
                    <p v-else-if="mode === 'register'" class="text-sm leading-6 text-[var(--text-muted)]">
                        Copy the code from your AppSumo purchase. Verify your email to activate ClipperDesk Solo Lifetime.
                    </p>
                    <p v-else-if="mode === 'recover'" class="text-sm leading-6 text-[var(--text-muted)]">
                        Your email is verified and your account details are saved. {{ savedCode ? 'Activate with your saved code below.' : 'Enter the code from your AppSumo purchase to finish.' }}
                    </p>
                    <p v-else-if="workspaces.length" class="text-sm leading-6 text-[var(--text-muted)]">
                        Choose the business that will use this purchase. Each code applies to one workspace.
                    </p>

                    <AppNotice v-if="failure" tone="error" title="This step isn’t complete yet">
                        <p>{{ failure }}</p>
                        <p v-if="activationRef || (blocked && reference)">Reference: {{ activationRef || reference }}</p>
                        <template #actions>
                            <a v-if="blocked || mode === 'verify' || failure.includes('support')" :href="`mailto:${page.props.brand?.support_email}`" class="inline-flex min-h-11 items-center text-sm font-semibold underline underline-offset-4">Contact support</a>
                            <a v-if="blocked && mode !== 'verify'" :href="route('appsumo.redeem')" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center text-sm font-semibold underline underline-offset-4">Open redemption page</a>
                        </template>
                    </AppNotice>
                    <AppNotice v-else-if="sent" tone="success" title="Verification email sent" description="Check your inbox and spam folder for the new link." />
                    <AppNotice v-else-if="mode === 'recover' && !savedCodeAvailable" tone="warning" title="Your saved code isn’t available">
                        <p>Check your AppSumo purchase for the code, or contact support with reference {{ activationRef }}.</p>
                        <template #actions>
                            <a :href="`mailto:${page.props.brand?.support_email}`" class="inline-flex min-h-11 items-center text-sm font-semibold underline underline-offset-4">Contact support</a>
                        </template>
                    </AppNotice>

                    <AppNotice v-if="mode === 'existing' && !workspaces.length" title="Use a workspace owner account" description="This account doesn’t own a workspace. Sign in as the owner of the workspace you want to use, or contact us if you need help.">
                        <template #actions>
                            <Link :href="route('logout')" method="post" as="button" class="inline-flex min-h-11 items-center text-sm font-semibold underline underline-offset-4">Sign out</Link>
                            <a :href="`mailto:${page.props.brand?.support_email}`" class="inline-flex min-h-11 items-center text-sm font-semibold underline underline-offset-4">Contact support</a>
                        </template>
                    </AppNotice>

                    <form v-else method="post" :action="route(mode === 'verify' ? 'appsumo.resend' : 'appsumo.redeem.store')" class="space-y-5" @submit.prevent="submit">
                        <input type="hidden" name="_token" :value="csrfToken" />
                        <div v-if="mode === 'existing'">
                            <InputLabel for="appsumo-business" value="Workspace" />
                            <select id="appsumo-business" v-model="form.business" name="business" required class="cd-auth-input mt-2 min-h-11 w-full rounded-md border border-[var(--border-default)] bg-[var(--surface-raised)] px-3" :aria-invalid="errors.business ? true : undefined" :aria-describedby="errors.business ? 'appsumo-business-error' : undefined">
                                <option value="" disabled>Choose your workspace</option>
                                <option v-for="workspace in workspaces" :key="workspace.publicId" :value="workspace.publicId">{{ workspace.name }}</option>
                            </select>
                            <InputError v-if="errors.business" id="appsumo-business-error" class="mt-2" :message="errors.business" />
                        </div>

                        <div v-if="mode !== 'verify' && (mode !== 'recover' || !savedCode)">
                            <InputLabel for="appsumo-code" value="AppSumo code" />
                            <TextInput id="appsumo-code" v-model="form.appsumo_code" name="appsumo_code" type="text" autocomplete="off" autocapitalize="characters" :spellcheck="false" maxlength="64" class="mt-2 block w-full" required :aria-invalid="errors.appsumo_code ? true : undefined" :aria-describedby="errors.appsumo_code ? 'appsumo-code-error' : undefined" />
                            <AppNotice v-if="errors.appsumo_code" id="appsumo-code-error" class="mt-3" tone="error" urgent title="Check your AppSumo code" :description="errors.appsumo_code">
                                <template #actions>
                                    <a :href="`mailto:${page.props.brand?.support_email}`" class="inline-flex min-h-11 items-center text-sm font-semibold underline underline-offset-4">Contact support</a>
                                </template>
                            </AppNotice>
                        </div>

                        <template v-if="mode === 'register'">
                            <div class="grid gap-5 sm:grid-cols-2">
                                <div v-for="field in fields" :key="field.key" :class="field.key === 'email' ? 'sm:col-span-2' : ''">
                                    <InputLabel :for="`appsumo-${field.key}`" :value="field.label" />
                                    <TextInput :id="`appsumo-${field.key}`" v-model="form[field.key]" :name="field.key" :type="field.type" :autocomplete="field.autocomplete" class="mt-2 block w-full" required :aria-invalid="errors[field.key] ? true : undefined" :aria-describedby="errors[field.key] ? `appsumo-${field.key}-error` : undefined" />
                                    <InputError v-if="errors[field.key]" :id="`appsumo-${field.key}-error`" class="mt-2" :message="errors[field.key]" />
                                </div>
                            </div>
                            <div v-if="page.props.jetstream.hasTermsAndPrivacyPolicyFeature" class="rounded-md border border-[var(--border-subtle)] bg-[var(--surface-subtle)] p-4">
                                <label for="appsumo-terms" class="flex cursor-pointer items-start gap-3">
                                    <Checkbox id="appsumo-terms" v-model:checked="form.terms" name="terms" required class="mt-0.5" :aria-invalid="errors.terms ? true : undefined" :aria-describedby="errors.terms ? 'appsumo-terms-error' : undefined" />
                                    <RegistrationTerms class="text-sm leading-6 text-[var(--text-default)]" :terms-url="route('terms.show')" :policy-url="route('policy.show')" />
                                </label>
                                <InputError v-if="errors.terms" id="appsumo-terms-error" class="mt-2" :message="errors.terms" />
                            </div>
                        </template>

                        <div class="flex flex-wrap items-center gap-3 pt-0.5">
                            <AppButton type="submit" :disabled="remaining > 0 || blocked" :loading="busy">
                                {{ busy ? 'Please wait…' : action }}
                            </AppButton>
                            <a v-if="mode === 'register'" :href="route('appsumo.sign-in')" class="inline-flex min-h-11 items-center text-sm font-semibold underline underline-offset-4">Sign in to an existing account</a>
                            <a v-if="mode === 'verify'" :href="route('profile.show')" class="inline-flex min-h-11 items-center text-sm font-semibold underline underline-offset-4">Edit email</a>
                            <button v-if="mode === 'recover' && savedCode" type="button" class="inline-flex min-h-11 items-center text-sm font-semibold underline underline-offset-4" @click="savedCode = false">Use a different code</button>
                        </div>
                        <p v-if="remaining > 0" class="text-sm text-[var(--text-muted)]">Try again in {{ remaining }} seconds.</p>
                    </form>
                </template>
            </div>
        </AuthenticationCard>
    </AuthLayout>
</template>
