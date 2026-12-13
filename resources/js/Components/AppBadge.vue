<script setup>
import { computed } from 'vue';

const props = defineProps({
    variant: { type: String, default: 'primary' }, // primary | accent | secondary | neutral | success
});

const classes = computed(() => {
    const variants = {
        primary: 'bg-primary-light/50 text-primary-dark',
        accent: 'bg-accent/10 text-accent',
        secondary: 'bg-secondary/10 text-secondary',
        neutral: 'bg-surface text-body border border-line',
        success: 'bg-emerald-50 text-emerald-700',
    };
    return `inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[12px] font-semibold ${variants[props.variant] ?? variants.primary}`;
});
</script>

<template>
    <span :class="classes"><slot /></span>
</template>
