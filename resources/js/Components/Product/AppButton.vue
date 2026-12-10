<script setup>
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    href: String,
    native: Boolean,
    variant: {
        type: String,
        default: 'primary',
        validator: value => ['primary', 'secondary', 'quiet', 'danger'].includes(value),
    },
    type: {
        type: String,
        default: 'button',
    },
    disabled: Boolean,
    loading: Boolean,
    size: { type: String, default: 'default', validator: value => ['default', 'small'].includes(value) },
});

const styles = {
    primary: 'border-transparent bg-[var(--action-primary)] text-white hover:bg-[var(--action-primary-hover)]',
    secondary: 'border-[var(--border-default)] bg-[var(--surface-raised)] text-[var(--text-strong)] hover:bg-[var(--surface-subtle)]',
    quiet: 'border-transparent bg-transparent text-[var(--text-default)] hover:bg-[var(--surface-subtle)]',
    danger: 'border-transparent bg-[var(--status-danger)] text-white hover:brightness-90',
};

const element = ref(null);
defineExpose({ focus: () => element.value?.$el?.focus?.() ?? element.value?.focus?.() });
</script>

<template>
    <component
        ref="element"
        :is="href && !disabled && !loading ? (native ? 'a' : Link) : 'button'"
        :href="disabled || loading ? undefined : href"
        :type="href && native && !disabled && !loading ? undefined : (href ? 'button' : type)"
        :disabled="disabled || loading"
        :aria-disabled="disabled || loading || undefined"
        :aria-busy="loading || undefined"
        :tabindex="(disabled || loading) && href ? -1 : undefined"
        @click="(disabled || loading) && $event.preventDefault()"
        :class="[
            styles[props.variant],
            'cd-app-button inline-flex max-w-full whitespace-normal items-center justify-center gap-2 border text-sm font-semibold transition-colors',
            size === 'small' ? 'cd-app-button-small' : '',
            disabled || loading ? 'cursor-not-allowed opacity-55' : '',
        ]"
    >
        <span v-if="loading" aria-hidden="true" class="size-4 animate-spin rounded-full border-2 border-current border-r-transparent motion-reduce:animate-none" />
        <slot />
    </component>
</template>
