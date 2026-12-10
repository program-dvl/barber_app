<script setup>
import { Head } from '@inertiajs/vue3';
import AppNotice from '@/Components/Product/AppNotice.vue';
import AppButton from '@/Components/Product/AppButton.vue';
import ProductMark from '@/Components/Product/ProductMark.vue';

defineProps({ businessName: String, phone: String, email: String });
</script>

<template>
    <Head title="Online booking unavailable"><meta head-key="robots" name="robots" content="noindex, follow" /></Head>
    <main class="cd-product-flow min-h-screen bg-[var(--surface-canvas)] px-4 py-8 sm:px-6">
        <div class="mx-auto max-w-xl [overflow-wrap:anywhere]">
            <ProductMark :show-tagline="false" />
            <h1 class="cd-page-title my-5 text-[var(--text-strong)]">{{ businessName }}</h1>
            <AppNotice title="Online booking is unavailable" description="Contact the business to arrange a new appointment. If you already have a booking, use the appointment link you received to view or manage it.">
                <template v-if="phone || email" #actions>
                    <AppButton v-if="phone" :href="`tel:${phone.replace(/[^+\d]/g, '')}`" native>Call the business</AppButton>
                    <AppButton v-if="email" :href="`mailto:${email}`" :variant="phone ? 'secondary' : 'primary'" native>Email the business</AppButton>
                </template>
            </AppNotice>
        </div>
    </main>
</template>
