<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    variant: { type: String, default: 'primary' }, // primary | accent | outline | ghost
    size: { type: String, default: 'md' }, // sm | md | lg
    href: { type: String, default: null },
    type: { type: String, default: 'button' },
    loading: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
});

const classes = computed(() => {
    const base = 'inline-flex items-center justify-center gap-2 rounded-xl font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-60';
    const sizes = {
        sm: 'min-h-[40px] px-4 text-sm',
        md: 'min-h-[44px] px-5 text-[15px]',
        lg: 'min-h-[52px] px-7 text-base',
    };
    const variants = {
        primary: 'bg-primary text-white hover:bg-primary-dark',
        accent: 'bg-accent text-white hover:brightness-95',
        outline: 'border border-line bg-white text-heading hover:border-primary hover:text-primary',
        ghost: 'text-primary hover:bg-primary-light/40',
    };
    return [base, sizes[props.size] ?? sizes.md, variants[props.variant] ?? variants.primary].join(' ');
});

const isAnchor = computed(() => props.href && (props.href.startsWith('#') || props.href.startsWith('http')));
const isDisabled = computed(() => props.disabled || props.loading);
</script>

<template>
    <a v-if="href && isAnchor" :href="href" :class="classes" :aria-disabled="isDisabled || undefined">
        <slot />
    </a>
    <Link v-else-if="href" :href="href" :class="classes" :aria-disabled="isDisabled || undefined">
        <slot />
    </Link>
    <button v-else :type="type" :class="classes" :disabled="isDisabled" :aria-busy="loading || undefined">
        <svg v-if="loading" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity="0.25" />
            <path d="M22 12a10 10 0 0 0-10-10v3a7 7 0 0 1 7 7h3z" fill="currentColor" />
        </svg>
        <slot />
    </button>
</template>
