<script setup>
defineProps({
    title: { type: String, required: true },
    description: { type: String, default: null },
});
</script>

<template>
    <div class="flex flex-col items-center rounded-2xl border border-dashed border-line bg-surface px-6 py-10 text-center">
        <svg class="mb-3 h-10 w-10 text-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
            <rect x="3" y="5" width="18" height="14" rx="2" />
            <path d="M3 10h18M8 15h4" stroke-linecap="round" />
        </svg>
        <h3>{{ title }}</h3>
        <p v-if="description" class="mt-1.5 max-w-md text-sm">{{ description }}</p>
        <div v-if="$slots.action" class="mt-5">
            <slot name="action" />
        </div>
    </div>
</template>
