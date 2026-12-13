<script setup>
import { computed } from 'vue';

const props = defineProps({
    title: { type: String, required: true },
    items: { type: Array, default: () => [] },
    emptyText: { type: String, default: 'No data yet.' },
});
const max = computed(() => Math.max(1, ...props.items.map((i) => i.value)));
</script>

<template>
    <div>
        <h3 class="mb-4">{{ title }}</h3>
        <p v-if="items.length === 0" class="text-sm">{{ emptyText }}</p>
        <ul v-else class="space-y-3">
            <li v-for="item in items" :key="item.label">
                <div class="mb-1 flex items-center justify-between gap-3 text-sm">
                    <span class="truncate font-medium text-heading">{{ item.label }}</span>
                    <span class="font-semibold text-primary-dark">{{ item.value }}</span>
                </div>
                <div class="h-2.5 overflow-hidden rounded-full bg-surface" role="img" :aria-label="`${item.label}: ${item.value}`">
                    <div class="h-full rounded-full bg-primary transition-all" :style="{ width: `${Math.round((item.value / max) * 100)}%` }" />
                </div>
            </li>
        </ul>
    </div>
</template>
