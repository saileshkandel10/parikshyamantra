<script setup>
import AppIcon from '@/Components/AppIcon.vue';

defineProps({
    title: { type: String, required: true },
    description: { type: String, default: null },
    icon: { type: String, default: 'inbox' },
});
</script>

<template>
    <div class="flex flex-col items-center rounded-2xl border border-dashed border-line bg-surface px-6 py-10 text-center">
        <span class="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-primary-light/60 text-primary"><AppIcon :name="icon" class="h-7 w-7" /></span>
        <h3>{{ title }}</h3>
        <p v-if="description" class="mt-1.5 max-w-md text-sm">{{ description }}</p>
        <div v-if="$slots.action" class="mt-5">
            <slot name="action" />
        </div>
    </div>
</template>
