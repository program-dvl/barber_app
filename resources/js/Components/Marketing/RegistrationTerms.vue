<script setup>
defineProps({ termsUrl: String, policyUrl: String });
</script>

<template>
    <span v-if="$t('checkbox.terms', { terms: termsUrl, policy: policyUrl }) === 'checkbox.terms'">
        I agree to the <a :href="termsUrl" class="underline">Terms of Service</a> and <a :href="policyUrl" class="underline">Privacy Policy</a>
    </span>
    <span v-else v-html="$t('checkbox.terms', { terms: termsUrl, policy: policyUrl })"></span>
</template>
