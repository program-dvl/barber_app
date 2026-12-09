<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import HelpScreenshot from '@/Components/Help/HelpScreenshot.vue';
import PublicContainer from '@/Components/Marketing/PublicContainer.vue';
import PublicCta from '@/Components/Marketing/PublicCta.vue';

defineProps({ solution: Object, startingPrice: { type: Object, default: null } });
const page = usePage();
const money = price => new Intl.NumberFormat('en-CA', { style: 'currency', currency: price.currency, maximumFractionDigits: 2 }).format(price.base_minor / 100);
</script>

<template>
    <section id="try-your-workflow" class="solution-section" aria-labelledby="solution-trial-title">
        <PublicContainer class="grid items-start gap-8 lg:grid-cols-2 lg:gap-12">
            <div>
                <p class="cd-eyebrow">The actual product · Fictional demo data</p>
                <h2 id="solution-trial-title" class="solution-section-title font-display">{{ solution.getting_started.title }}</h2>
                <p class="solution-body">{{ solution.getting_started.body }}</p>
                <HelpScreenshot v-if="solution.screenshots?.length" :media="solution.screenshots[0]" />
                <Link :href="route('marketing.product-tour')" class="solution-text-link inline-flex min-h-11">Explore the complete product walkthrough</Link>
            </div>
            <div class="rounded-2xl border border-[var(--border-subtle)] bg-[var(--surface-raised)] p-6 sm:p-8">
                <h3 class="font-display text-2xl font-semibold text-[var(--text-strong)]">Start with one service</h3>
                <ol class="solution-journey mt-5">
                    <li v-for="(step, index) in solution.getting_started.steps" :key="step.title">
                        <span aria-hidden="true">{{ index + 1 }}</span>
                        <div><h4 class="font-semibold text-[var(--text-strong)]">{{ step.title }}</h4><p class="mt-2 leading-7 text-[var(--text-muted)]">{{ step.body }}</p></div>
                    </li>
                </ol>
                <p v-if="startingPrice" class="mt-6 font-semibold text-[var(--text-strong)]">From {{ money(startingPrice) }}/month after the trial, before tax.</p>
                <p v-if="startingPrice" class="mt-2 text-sm leading-7 text-[var(--text-muted)]">Billed in {{ startingPrice.currency }}. Includes {{ startingPrice.included_locations }} location and {{ startingPrice.included_staff }} bookable staff member. Extra locations, staff and messaging may cost more.</p>
                <Link :href="route('marketing.pricing')" class="solution-text-link mt-3 inline-flex min-h-11">Calculate your team’s price</Link>
                <p v-if="!page.props.auth?.user" class="mt-5 leading-7 text-[var(--text-muted)]">{{ page.props.publicTrial.months }} months free after email verification. No card required. No automatic charge.</p>
                <div class="mt-5 flex flex-wrap gap-3">
                    <PublicCta :context="`solution_${solution.slug}_evidence`" />
                    <Link :href="`${route('marketing.live-demo')}#demo-result`" class="cd-button cd-button-secondary">Book a free live demo</Link>
                </div>
            </div>
        </PublicContainer>
    </section>
</template>
