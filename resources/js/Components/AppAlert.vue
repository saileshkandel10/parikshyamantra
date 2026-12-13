<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
    variant: { type: String, default: 'info' }, // info | success | warning | error
    title: { type: String, default: null },
    dismissible: { type: Boolean, default: false },
});

const visible = ref(true);

const classes = computed(() => {
    const variants = {
        info: 'border-primary-light bg-primary-light/25 text-heading',
        success: 'border-emerald-200 bg-emerald-50 text-emerald-900',
        warning: 'border-amber-200 bg-amber-50 text-amber-900',
        error: 'border-red-200 bg-red-50 text-red-900',
    };
    return `flex items-start gap-3 rounded-2xl border px-4 py-3.5 text-sm ${variants[props.variant] ?? variants.info}`;
});
</script>

<template>
    <div v-if="visible" :class="classes" role="alert">
        <svg class="mt-0.5 h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 8h.01M12 11v5" stroke-linecap="round" />
        </svg>
        <div class="min-w-0 flex-1">
            <p v-if="title" class="font-semibold">{{ title }}</p>
            <div><slot /></div>
        </div>
        <button
            v-if="dismissible"
            type="button"
            class="-m-1 flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg"
            aria-label="Dismiss"
            @click="visible = false"
        >
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M6 6l12 12M18 6L6 18" stroke-linecap="round" />
            </svg>
        </button>
    </div>
</template>
