<script setup>
import { inject as injectRoute } from 'vue';
const route = injectRoute('route');
import { computed } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { CheckBadgeIcon } from '@heroicons/vue/24/outline';
import AppNotice from '@/Components/Product/AppNotice.vue';
import RegistrationTerms from '@/Components/Marketing/RegistrationTerms.vue';
import AuthenticationCard from '@/Components/Profile/AuthenticationCard.vue';
import Checkbox from '@/Components/Profile/Checkbox.vue';
import Google from '@/Components/Social/Google.vue';
import InputError from '@/Components/Profile/InputError.vue';
import InputLabel from '@/Components/Profile/InputLabel.vue';
import PrimaryButton from '@/Components/Profile/PrimaryButton.vue';
import TextInput from '@/Components/Profile/TextInput.vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';

const page = usePage();
const googleRegistration = computed(() => page.props.googleAuth?.pending_registration ?? null);
const selection = googleRegistration.value ? { plan: googleRegistration.value.selected_plan, interval: googleRegistration.value.selected_interval, locations: googleRegistration.value.selected_locations, staff: googleRegistration.value.selected_staff } : page.props.signupIntent ?? null;
const form = useForm({
    name: googleRegistration.value?.name ?? '', business_name: '', email: googleRegistration.value?.email ?? '',
    password: '', password_confirmation: '', terms: false,
    selected_plan: selection?.plan ?? null, selected_interval: selection?.interval ?? null, selected_locations: selection?.locations ?? null, selected_staff: selection?.staff ?? null,
});
const submit = () => form.post(googleRegistration.value ? route('auth.google.register') : route('register'), { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <AuthLayout
        title="Create your workspace"
        eyebrow="Your free trial"
        heading="Start with one service. Build your working day."
        description="Review your services, team and hours before sharing your booking page."
        image="/images/marketing/editorial/company-story.webp"
        image-alt="A group of beauty, wellness and service professionals sharing a natural moment in their studio."
        image-caption="For independent owners and growing teams alike."
    >
        <AuthenticationCard embedded wide>
            <div class="mb-7 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-[var(--brand-accent)]">Your business account</p>
                    <h1 class="cd-display mt-3 text-2xl font-semibold leading-tight tracking-[-0.05em] text-[var(--text-strong)]">{{ googleRegistration ? 'Finish creating your account' : 'Start your free trial' }}</h1>
                    <p class="mt-3 max-w-xl text-base leading-7 text-[var(--text-muted)]">{{ googleRegistration ? 'Google verified your email. Add your business details to prepare your workspace.' : `Create your account, then verify your email to begin ${page.props.publicTrial.months} months free. No card required. No automatic charge.` }}</p>
                </div>
            </div>

            <AppNotice v-if="$page.props.errors?.google" class="mb-5" tone="error" title="Google signup did not finish" :description="$page.props.errors.google" />

            <template v-if="!googleRegistration">
                <Google intent="register" :plan="selection?.plan" :interval="selection?.interval" :locations="selection?.locations" :staff="selection?.staff" />
                <div v-if="$page.props.googleAuth?.enabled" class="my-6 flex items-center gap-3" aria-hidden="true"><div class="h-px flex-1 bg-[var(--border-subtle)]"></div><span class="text-[0.7rem] font-bold uppercase tracking-[0.12em] text-[var(--text-muted)]">or create with email</span><div class="h-px flex-1 bg-[var(--border-subtle)]"></div></div>
            </template>
            <div v-else class="mb-6 flex items-center gap-3 rounded-[var(--radius-lg)] border border-[var(--status-success)]/20 bg-[var(--status-success-soft)] p-4">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[var(--surface-raised)] text-[var(--status-success)] shadow-sm"><CheckBadgeIcon class="size-6" aria-hidden="true" /></span>
                <div class="min-w-0"><p class="text-xs font-bold uppercase tracking-[0.1em] text-[var(--status-success)]">Verified by Google</p><p class="mt-0.5 truncate text-sm font-semibold text-[var(--text-strong)]">{{ googleRegistration.email }}</p></div>
            </div>

            <form @submit.prevent="submit" class="space-y-5">
                <div v-if="selection?.plan && selection?.interval" class="rounded-[var(--radius-md)] border border-[var(--status-info)]/20 bg-[var(--status-info-soft)] p-3.5 text-sm leading-6 text-[var(--text-default)]" role="status">Your selection: <strong>{{ selection.locations }} {{ selection.locations === 1 ? 'location' : 'locations' }} and {{ selection.staff }} bookable staff</strong>, billed {{ selection.interval === 'annual' ? 'yearly' : 'monthly' }}. You can review it after setup. No charge now.</div>
                <InputError :message="form.errors.selected_plan" /><InputError :message="form.errors.selected_locations" /><InputError :message="form.errors.selected_staff" />

                <div class="grid gap-5 sm:grid-cols-2">
                    <div><InputLabel for="business_name" :value="$t('Business name')" /><TextInput id="business_name" v-model="form.business_name" type="text" class="mt-2 block w-full" required autofocus autocomplete="organization" placeholder="North & Main Studio"  :aria-invalid="form.errors.business_name ? true : undefined" :aria-describedby="form.errors.business_name ? 'business_name-error' : undefined"/><InputError class="mt-2" :message="form.errors.business_name"  id="business_name-error"/></div>
                    <div><InputLabel for="name" :value="$t('Your full name')" /><TextInput id="name" v-model="form.name" type="text" class="mt-2 block w-full" required autocomplete="name" placeholder="Alex Morgan"  :aria-invalid="form.errors.name ? true : undefined" :aria-describedby="form.errors.name ? 'name-error' : undefined"/><InputError class="mt-2" :message="form.errors.name"  id="name-error"/></div>
                </div>

                <div><InputLabel for="email" :value="$t('Email address')" /><TextInput id="email" v-model="form.email" type="email" class="mt-2 block w-full" :readonly="Boolean(googleRegistration)" required autocomplete="username" placeholder="you@example.com"  :aria-invalid="form.errors.email ? true : undefined" :aria-describedby="form.errors.email ? 'email-error' : undefined"/><p v-if="googleRegistration" class="mt-1.5 text-xs text-[var(--text-muted)]">This verified Google email will be used for account access.</p><InputError class="mt-2" :message="form.errors.email"  id="email-error"/></div>

                <div v-if="!googleRegistration" class="grid gap-5 sm:grid-cols-2">
                    <div><InputLabel for="password" :value="$t('Password')" /><TextInput id="password" v-model="form.password" type="password" class="mt-2 block w-full" required autocomplete="new-password" placeholder="At least 8 characters"  :aria-invalid="form.errors.password ? true : undefined" :aria-describedby="form.errors.password ? 'password-error' : undefined"/><InputError class="mt-2" :message="form.errors.password"  id="password-error"/></div>
                    <div><InputLabel for="password_confirmation" :value="$t('Confirm password')" /><TextInput id="password_confirmation" v-model="form.password_confirmation" type="password" class="mt-2 block w-full" required autocomplete="new-password" placeholder="Repeat your password"  :aria-invalid="form.errors.password_confirmation ? true : undefined" :aria-describedby="form.errors.password_confirmation ? 'password_confirmation-error' : undefined"/><InputError class="mt-2" :message="form.errors.password_confirmation"  id="password_confirmation-error"/></div>
                </div>

                <div v-if="$page.props.jetstream.hasTermsAndPrivacyPolicyFeature" class="rounded-[var(--radius-md)] border border-[var(--border-subtle)] bg-[var(--surface-subtle)] p-4">
                    <label for="terms" class="flex cursor-pointer items-start gap-3"><Checkbox id="terms" v-model:checked="form.terms" name="terms" required class="mt-0.5" /><RegistrationTerms class="text-sm leading-6 text-[var(--text-default)]" :terms-url="route('terms.show')" :policy-url="route('policy.show')" /></label><InputError class="mt-2" :message="form.errors.terms" />
                </div>

                <PrimaryButton class="w-full justify-center" :class="{ 'opacity-75': form.processing }" :disabled="form.processing">{{ form.processing ? $t('Creating your account…') : (googleRegistration ? $t('Create workspace and continue') : $t('Create account and verify email')) }}</PrimaryButton>
            </form>

            <p class="mt-6 text-center text-sm text-[var(--text-muted)]">Already have a workspace? <Link :href="route('login')" class="font-bold text-[var(--brand-secondary)] hover:underline">Sign in</Link></p>
        </AuthenticationCard>
    </AuthLayout>
</template>
