<script setup>
import ProductMark from '@/Components/Product/ProductMark.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { getMarketingAnalytics } from '@/Support/googleAnalytics';

const page = usePage();
const hasRoute = (name) => Boolean(page.props.ziggy?.routes?.[name]);

const groups = computed(() => [
    {
        label: 'Product',
        links: [
            ['Features', 'marketing.features'],
            ['Product walkthrough', 'marketing.product-tour'],
            ['Pricing', 'marketing.pricing'],
            ['Security', 'marketing.security'],
        ],
    },
    {
        label: 'Explore',
        links: [
            ['Solutions', 'marketing.solutions'],
            ['Use cases', 'marketing.use-cases'],
            ['Resources', 'marketing.resources'],
            ['No-show calculator', 'marketing.tools.no-show'],
            ['Help Center', 'help.index'],
            ['Find a salon · Marketplace', 'marketplace.discover'],
        ],
    },
    {
        label: 'Company',
        links: [
            [`About ${page.props.brand?.product_name || 'ClipperDesk'}`, 'marketing.company'],
            ['Contact us', 'marketing.contact'],
            ['Book a free demo', 'marketing.live-demo'],
            ['Privacy policy', 'policy.show'],
            ['Terms of service', 'terms.show'],
            ['Refund policy', 'refund.show'],
        ],
    },
].map((group) => ({
    ...group,
    links: group.links.filter(([, routeName]) => hasRoute(routeName)),
})).filter((group) => group.links.length));
</script>

<template>
    <footer class="cd-marketing-footer border-t border-white/10 bg-[#090d1a] text-white">
        <div class="cd-public-container py-14 sm:py-18">
            <div class="grid gap-12 lg:grid-cols-[1.35fr_2fr]">
                <div>
                    <Link :href="route('marketing.home')" class="inline-flex min-h-11 items-center rounded-lg" :aria-label="`${page.props.brand?.product_name || 'ClipperDesk'} home`">
                        <ProductMark inverse />
                    </Link>
                    <p class="mt-6 max-w-md text-sm leading-7 text-slate-400">
                        Booking, client records, team schedules and checkout for appointment-led service businesses.
                    </p>
                    <a href="https://www.producthunt.com/products/clipperdesk?launch=clipperdesk"
                       target="_blank" rel="noopener noreferrer"
                       class="mt-5 inline-flex min-h-11 max-w-full rounded-xl focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white"
                       aria-label="Explore ClipperDesk on Product Hunt (opens in a new tab)">
                        <img src="/images/producthunt/clipperdesk.svg" alt="Find us on Product Hunt" width="210" height="54" loading="lazy" class="h-auto max-w-full" />
                    </a>
                </div>

                <div class="grid gap-9 sm:grid-cols-3">
                    <nav v-for="group in groups" :key="group.label" :aria-label="`${group.label} links`">
                        <h2 class="text-xs font-semibold text-slate-400">{{ group.label }}</h2>
                        <ul class="mt-4 space-y-2">
                            <li v-for="[label, routeName] in group.links" :key="routeName">
                                <Link :href="route(routeName)" class="inline-flex min-h-11 items-center rounded-md text-sm font-semibold text-slate-300 underline-offset-4 hover:text-white hover:underline">
                                    {{ label }}
                                </Link>
                            </li>
                        </ul>
                    </nav>
                </div>
            </div>

            <div class="mt-12 flex flex-col gap-3 border-t border-white/10 pt-6 text-xs leading-6 text-slate-400 sm:flex-row sm:items-center sm:justify-between">
                <p>© {{ new Date().getFullYear() }} {{ page.props.brand?.product_name || 'ClipperDesk' }}.</p>
                <button v-if="page.props.publicAnalytics" type="button" class="inline-flex min-h-11 items-center rounded-md text-sm text-slate-300 underline underline-offset-4 hover:text-white" @click="getMarketingAnalytics()?.openPreferences()">Cookie settings</button>
            </div>
        </div>
    </footer>
</template>
