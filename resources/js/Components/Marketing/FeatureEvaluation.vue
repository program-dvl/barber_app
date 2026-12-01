<script setup>
import PublicContainer from '@/Components/Marketing/PublicContainer.vue';
import { Link } from '@inertiajs/vue3';
defineProps({ evaluation: Object });
</script>

<template>
    <section v-if="evaluation" class="cd-public-section" aria-labelledby="feature-evaluation-title">
        <PublicContainer>
            <h2 id="feature-evaluation-title" class="font-display text-3xl font-semibold text-[var(--text-strong)]">{{ evaluation.title }}</h2>
            <p class="mt-5 max-w-4xl leading-8 text-[var(--text-muted)]">{{ evaluation.intro }}</p>
            <div class="mt-8 hidden overflow-x-auto rounded-xl border border-[var(--border-subtle)] sm:block" role="region" :aria-label="evaluation.title" tabindex="0">
                <table class="w-full min-w-[36rem] text-left text-sm leading-7">
                    <caption class="sr-only">{{ evaluation.title }}</caption>
                    <thead class="bg-[var(--surface-subtle)]"><tr><th v-for="column in evaluation.columns" :key="column" scope="col" class="p-4 font-bold text-[var(--text-strong)]">{{ column }}</th></tr></thead>
                    <tbody><tr v-for="row in evaluation.rows" :key="row[0]" class="border-t border-[var(--border-subtle)]"><th scope="row" class="w-1/4 p-4 align-top font-semibold">{{ row[0] }}</th><td class="w-1/3 p-4 align-top">{{ row[1] }}</td><td class="p-4 align-top">{{ row[2] }}</td></tr></tbody>
                </table>
            </div>
            <dl class="mt-8 space-y-5 sm:hidden">
                <div v-for="row in evaluation.rows" :key="row[0]" class="rounded-xl border border-[var(--border-subtle)] p-5">
                    <dt class="font-bold leading-7 text-[var(--text-strong)]">{{ row[0] }}</dt>
                    <dd class="mt-4 leading-7"><span class="block font-semibold">{{ evaluation.columns[1] }}</span>{{ row[1] }}</dd>
                    <dd class="mt-4 leading-7"><span class="block font-semibold">{{ evaluation.columns[2] }}</span>{{ row[2] }}</dd>
                </div>
            </dl>
            <p class="mt-6 max-w-4xl leading-8 text-[var(--text-muted)]">{{ evaluation.boundary }}</p>
            <ul class="mt-5 flex flex-wrap gap-x-7 gap-y-3"><li v-for="link in evaluation.links" :key="link.href"><Link :href="link.href" class="cd-arrow-link inline-flex min-h-11 items-center underline">{{ link.label }}</Link></li></ul>
        </PublicContainer>
    </section>
</template>
