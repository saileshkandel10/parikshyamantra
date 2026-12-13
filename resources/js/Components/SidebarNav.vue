<script setup>
import { Link } from '@inertiajs/vue3';

// items: [{ label, href, active }] or section headings { heading: true, label }
defineProps({
    items: { type: Array, required: true },
    label: { type: String, default: 'Dashboard navigation' },
});

defineEmits(['navigate']);
</script>

<template>
    <nav :aria-label="label" class="space-y-1">
        <template v-for="(item, index) in items" :key="item.href ?? `heading-${index}`">
        <p
            v-if="item.heading"
            class="px-3.5 pb-1.5 pt-5 text-[12px] font-bold uppercase tracking-wide text-body first:pt-1"
        >
            {{ item.label }}
        </p>
        <Link
            v-else
            :href="item.href"
            class="flex min-h-[44px] items-center gap-3 rounded-xl px-3.5 text-[15px] font-medium transition"
            :class="item.active
                ? 'bg-primary text-white'
                : 'text-heading hover:bg-primary-light/35 hover:text-primary-dark'"
            :aria-current="item.active ? 'page' : undefined"
            @click="$emit('navigate')"
        >
            <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <rect x="3" y="3" width="7" height="7" rx="1.5" />
                <rect x="14" y="3" width="7" height="7" rx="1.5" />
                <rect x="3" y="14" width="7" height="7" rx="1.5" />
                <rect x="14" y="14" width="7" height="7" rx="1.5" />
            </svg>
            <span class="truncate">{{ item.label }}</span>
        </Link>
        </template>
    </nav>
</template>
