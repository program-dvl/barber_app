<script setup>
import { computed, ref } from 'vue';
import SetupSupport from '@/Components/Marketing/SetupSupport.vue';
import Breadcrumbs from '@/Components/Marketing/Breadcrumbs.vue';
import ConversionBand from '@/Components/Marketing/ConversionBand.vue';
import HelpScreenshot from '@/Components/Help/HelpScreenshot.vue';
import PublicContainer from '@/Components/Marketing/PublicContainer.vue';
import PublicCta from '@/Components/Marketing/PublicCta.vue';
import HomeLayout from '@/Layouts/HomeLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import '../../../css/help-center.css';
import '../../../css/launch-pages.css';

const props = defineProps({ steps: Array, seo: Object });
const selected = ref(0);
const current = computed(() => props.steps[selected.value]);
const scenes = [
    { label: 'Book', time: 'Before the visit', title: 'A booking that fits their day.', detail: 'Choose a service. Find a time. Receive a confirmation.', tag: 'Online booking' },
    { label: 'Plan', time: 'The working day', title: 'Everyone knows what comes next.', detail: 'Appointments, working hours and blocked time, together.', tag: 'Team calendar' },
    { label: 'Welcome', time: 'An unexpected arrival', title: 'Make room for the next client.', detail: 'Review the wait and the full service window before assigning.', tag: 'Walk-in queue' },
    { label: 'Remember', time: 'A familiar face', title: 'Start with the details that matter.', detail: 'Visit history and preferences, with access for the right people.', tag: 'Client context' },
    { label: 'Finish', time: 'A clear close', title: 'The visit becomes a complete record.', detail: 'Review the sale, record payment received and issue a receipt.', tag: 'Recorded checkout' },
];
</script>

<template>
    <HomeLayout>
        <Head :title="seo.title" />
        <section class="cd-public-section launch-tour-hero">
            <PublicContainer>
                <Breadcrumbs :items="[{ label: 'Home', href: route('marketing.home') }, { label: 'Product walkthrough' }]" />
                <p class="cd-eyebrow mt-9">Product walkthrough</p>
                <h1 class="mt-5 max-w-4xl font-display cd-public-title font-semibold leading-tight tracking-tight">One visit.<br>Everything connected.</h1>
                <p class="mt-7 max-w-3xl text-lg leading-8">Explore appointment scheduling software through a complete working day: online bookings, walk-ins, client details and recorded checkout. For teams across beauty, wellness, fitness, health and pet care.</p>
                <div class="mt-8 flex flex-wrap gap-3"><PublicCta context="product_tour_hero" /><Link :href="route('marketing.pricing')" class="cd-button cd-button-secondary">Check pricing</Link></div>
            </PublicContainer>
        </section>
        <section class="launch-story-section" aria-labelledby="tour-story-title">
            <PublicContainer>
                <div class="launch-story-head"><div><p class="cd-eyebrow">Explore the flow</p><h2 id="tour-story-title">A smoother day, one moment at a time.</h2></div><p>Choose a moment to see how the work connects. This is an illustrative guide, not a live booking.</p></div>
                <div class="launch-story">
                    <div class="launch-story-art"><img src="/images/marketing/editorial/connected-day.webp" alt="Professionals planning their day in a light-filled service business" width="1200" height="800" fetchpriority="high"><span class="launch-image-note">Illustrative scene</span></div>
                    <div class="launch-story-content"><div class="launch-story-choices" aria-label="Choose a moment"><button v-for="(scene, index) in scenes" :key="scene.label" type="button" :aria-pressed="selected === index" @click="selected = index">{{ scene.label }}</button></div>
                        <div class="launch-story-result" aria-live="polite" aria-atomic="true"><p class="cd-eyebrow">{{ scenes[selected].time }}</p><h3>{{ scenes[selected].title }}</h3><p>{{ scenes[selected].detail }}</p><span class="launch-story-tag">{{ scenes[selected].tag }}</span></div>
                        <a :href="`#${current.id}`" class="cd-button cd-button-secondary">Explore this part of the visit</a>
                    </div>
                </div>
            </PublicContainer>
        </section>
        <nav aria-label="Walkthrough steps" class="border-b border-[var(--border-subtle)] bg-white py-5">
            <PublicContainer class="flex flex-wrap gap-x-6 gap-y-3"><a v-for="(step, index) in steps" :key="step.id" :href="`#${step.id}`" class="inline-flex min-h-11 items-center font-semibold text-[var(--brand-primary)] underline underline-offset-4">{{ index + 1 }}. {{ step.id === 'clients' ? 'Client history' : step.id.charAt(0).toUpperCase() + step.id.slice(1) }}</a></PublicContainer>
        </nav>
        <section v-for="(step, index) in steps" :id="step.id" :key="step.id" class="cd-public-section launch-tour-step scroll-mt-28 border-b border-[var(--border-subtle)]">
            <PublicContainer class="grid items-start gap-10 lg:grid-cols-[0.8fr_1.2fr]">
                <div>
                    <p class="cd-eyebrow">Step {{ index + 1 }}</p>
                    <h2 class="mt-4 font-display text-3xl font-semibold text-[var(--text-strong)]">{{ step.title }}</h2>
                    <p class="mt-5 leading-8 text-[var(--text-muted)]">{{ step.body }}</p>
                    <h3 class="mt-7 text-lg font-bold text-[var(--text-strong)]">What to check in your trial</h3>
                    <p class="mt-3 leading-8 text-[var(--text-muted)]">{{ step.check }}</p>
                    <div class="mt-6 flex flex-wrap gap-3"><Link :href="route('marketing.features.show', step.feature)" class="cd-button cd-button-secondary">Explore this feature</Link><Link :href="route('help.article', step.help)" class="cd-button cd-button-quiet">Read the step-by-step help</Link></div>
                </div>
                <div class="min-w-0"><HelpScreenshot v-for="media in step.screenshots" :key="media.key" :media="media" /></div>
            </PublicContainer>
        </section>
        <section class="cd-public-section"><PublicContainer><h2 class="font-display text-3xl font-semibold text-[var(--text-strong)]">Try the workflow for your business.</h2><p class="mt-5 max-w-3xl leading-8 text-[var(--text-muted)]">The screenshots use example businesses and sample data. Your services, hours, permissions and booking rules determine the choices your team and clients see. Specialist clinical records, payroll, memberships and automated marketing campaigns are not included.</p><div class="mt-6 flex flex-wrap gap-3"><Link :href="route('marketing.solutions')" class="cd-button cd-button-secondary">Find your business type</Link><Link :href="route('marketing.guides.show', 'daily-operations-checklist')" class="cd-button cd-button-quiet">Get the daily checklist</Link></div></PublicContainer></section>
        <SetupSupport />
        <ConversionBand title="Make the next day easier to run." description="Add your services and staff, preview booking and try a complete visit before publishing your page." context="product_tour_final" />
    </HomeLayout>
</template>
