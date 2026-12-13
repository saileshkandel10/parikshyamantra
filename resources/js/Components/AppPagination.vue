<script setup>
import { Link } from '@inertiajs/vue3';

// Expects Laravel paginator `links` array: [{ url, label, active }]
defineProps({
    links: { type: Array, default: () => [] },
});
</script>

<template>
    <nav v-if="links.length > 3" class="flex flex-wrap items-center gap-1.5" aria-label="Pagination">
        <template v-for="(link, index) in links" :key="index">
            <span
                v-if="!link.url"
                class="flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-line px-3 text-sm text-body/60"
                aria-hidden="true"
                v-html="link.label"
            />
            <Link
                v-else
                :href="link.url"
                class="flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border px-3 text-sm font-semibold transition"
                :class="link.active
                    ? 'border-primary bg-primary text-white'
                    : 'border-line bg-white text-heading hover:border-primary hover:text-primary'"
                :aria-current="link.active ? 'page' : undefined"
                v-html="link.label"
            />
        </template>
    </nav>
</template>
