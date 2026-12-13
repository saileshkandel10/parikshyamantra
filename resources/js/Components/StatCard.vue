<script setup>
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';

defineProps({
    label: { type: String, required: true },
    value: { type: [Number, String], required: true },
    note: { type: String, default: null },
    href: { type: String, default: null },
    action: { type: String, default: null },
});
</script>

<template>
    <AppCard>
        <p class="text-sm font-medium">{{ label }}</p>
        <p class="mt-2 text-[32px] font-bold leading-none text-heading">{{ value }}</p>
        <p v-if="note" class="mt-2 text-[13px]">{{ note }}</p>
        <AppButton v-if="href && action" variant="ghost" size="sm" :href="href" class="mt-2 -ml-3">
            {{ action }} →
        </AppButton>
    </AppCard>
</template>
