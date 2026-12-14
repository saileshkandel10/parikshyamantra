<script setup>
import AppIcon from '@/Components/AppIcon.vue';

defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    icon: { type: String, default: null },
});
</script>

<template>
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div class="flex min-w-0 items-start gap-3.5">
            <span v-if="icon" class="mt-1 hidden h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-primary to-navy text-white shadow-md shadow-primary/25 sm:flex">
                <AppIcon :name="icon" class="h-[22px] w-[22px]" />
            </span>
            <div class="min-w-0">
            <h1 class="text-[clamp(24px,3vw,32px)]">{{ title }}</h1>
            <p v-if="subtitle" class="mt-1 text-sm">{{ subtitle }}</p>
            </div>
        </div>
        <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>
