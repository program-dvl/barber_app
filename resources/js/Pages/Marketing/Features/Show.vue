<script setup>
import FeatureEvaluation from '@/Components/Marketing/FeatureEvaluation.vue';
import RelatedReading from '@/Components/Marketing/RelatedReading.vue';
import SetupSupport from '@/Components/Marketing/SetupSupport.vue';
import ProductEvidence from '@/Components/Marketing/ProductEvidence.vue';
import PublicCta from '@/Components/Marketing/PublicCta.vue';
import Breadcrumbs from '@/Components/Marketing/Breadcrumbs.vue';
import ConversionBand from '@/Components/Marketing/ConversionBand.vue';
import PublicContainer from '@/Components/Marketing/PublicContainer.vue';
import SectionHeading from '@/Components/Marketing/SectionHeading.vue';
import HomeLayout from '@/Layouts/HomeLayout.vue';
import { featureVisuals, marketingFamilyVisuals, visualFor } from '@/Support/marketingVisuals';
import { CheckCircleIcon, ExclamationTriangleIcon } from '@heroicons/vue/24/outline';
import { Head, Link } from '@inertiajs/vue3';

defineProps({ feature: Object, evaluation: Object, related: Array, reading: Array, seo: Object });
</script>

<template>
    <HomeLayout>
        <Head :title="seo.title" />
        <section class="cd-public-section cd-family-hero" data-tone="cyan">
            <PublicContainer>
                <Breadcrumbs class="text-white/70" :items="[
                    { label: 'Home', href: route('marketing.home') },
                    { label: 'Features', href: route('marketing.features') },
                    { label: feature.label },
                ]" />
                <div class="cd-family-hero-grid mt-10">
                    <div class="cd-family-hero-copy">
                        <p class="cd-eyebrow">{{ feature.label }}</p>
                        <h1 class="mt-5 max-w-4xl font-display cd-public-title font-semibold leading-[0.98] tracking-[-0.055em] text-balance">{{ feature.title }}</h1>
                        <p class="mt-7 max-w-3xl text-lg leading-8 sm:text-xl">{{ feature.description }}</p>
                        <div class="mt-8 flex flex-wrap gap-3"><PublicCta :context="`feature_${feature.slug}_hero`" /><Link :href="route('marketing.product-tour')" class="cd-button cd-button-hero-secondary">See the product walkthrough</Link></div>
                    </div>
                    <figure class="cd-family-hero-media">
                        <img class="cd-family-hero-image" :src="visualFor(featureVisuals, feature.slug, marketingFamilyVisuals.product).src" :alt="visualFor(featureVisuals, feature.slug, marketingFamilyVisuals.product).alt" width="1536" height="1024" fetchpriority="high" />

                    </figure>
                </div>
            </PublicContainer>
        </section>

        <section class="-mt-8 px-4 pb-4 sm:-mt-12">
            <div class="cd-answer-panel relative z-10 mx-auto max-w-4xl">
                <p class="cd-eyebrow">Overview</p>
                <p class="mt-4 text-lg leading-8 text-[var(--text-default)]">{{ feature.definition }}</p>
            </div>
        </section>

        <section class="cd-public-section">
            <PublicContainer>
                <SectionHeading eyebrow="Your workflow" title="How it works" />
                <ol class="cd-story-list mt-12">
                    <li v-for="(step, index) in feature.workflow" :key="step.title" class="cd-story-row">
                        <span class="cd-story-number" aria-hidden="true">0{{ index + 1 }}</span>
                        <h3 class="font-display text-2xl font-bold leading-tight text-[var(--text-strong)]">{{ step.title }}</h3>
                        <p class="leading-8 text-[var(--text-muted)]">{{ step.body }}</p>
                    </li>
                </ol>
            </PublicContainer>
        </section>

        <FeatureEvaluation :evaluation="evaluation" />

        <section class="cd-public-section cd-dark-proof">
            <PublicContainer class="grid gap-12 lg:grid-cols-2">
                <div>
                    <h2 class="font-display text-3xl leading-tight">What you can do</h2>
                    <ul class="mt-7 space-y-4">
                        <li v-for="item in feature.proof" :key="item" class="flex gap-3 leading-7 text-white/82">
                            <CheckCircleIcon class="mt-1 size-5 shrink-0 text-[var(--brand-accent-soft)]" aria-hidden="true" />
                            <span>{{ item }}</span>
                        </li>
                    </ul>

                </div>
                <div>
                    <h2 class="font-display text-3xl leading-tight">Important limits</h2>
                    <ul class="mt-7 space-y-4">
                        <li v-for="item in feature.limitations" :key="item" class="flex gap-3 leading-7 text-white/82">
                            <ExclamationTriangleIcon class="mt-1 size-5 shrink-0 text-[var(--brand-accent-soft)]" aria-hidden="true" />
                            <span>{{ item }}</span>
                        </li>
                    </ul>
                </div>
            </PublicContainer>
        </section>

        <section class="cd-public-section">
            <PublicContainer>
                <SectionHeading eyebrow="Continue the workflow" title="Explore what connects next" />
                <div class="cd-visual-card-grid mt-10">
                    <article v-for="item in related" :key="item.slug" class="cd-visual-card">
                        <div class="cd-visual-card-media"><img class="cd-visual-card-image" :src="visualFor(featureVisuals, item.slug, marketingFamilyVisuals.product).src" :alt="visualFor(featureVisuals, item.slug, marketingFamilyVisuals.product).alt" width="1536" height="1024" loading="lazy" /></div>
                        <div class="cd-visual-card-body min-h-0">
                            <p class="cd-eyebrow">{{ item.label }}</p>
                            <h3 class="mt-4 text-xl font-extrabold text-[var(--text-strong)]">{{ item.title }}</h3>
                            <Link :href="route('marketing.features.show', item.slug)" class="cd-arrow-link mt-5">Read this feature</Link>
                        </div>
                    </article>
                </div>
            </PublicContainer>
        </section>

        <ProductEvidence v-if="feature.screenshots?.length || feature.faqs?.length" :screenshots="feature.screenshots" :scenario="feature.scenario" :walkthrough="feature.walkthrough" :faqs="feature.faqs" :context="`feature_${feature.slug}_evidence`" />

        <RelatedReading :items="reading" />
        <SetupSupport />
        <ConversionBand :title="`Bring ${feature.label.toLowerCase()} into your working day.`" description="Set up your services and team, then preview your booking page before sharing it." :context="`feature_${feature.slug}_final`" />
    </HomeLayout>
</template>
