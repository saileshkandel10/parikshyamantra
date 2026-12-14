<script setup>
import { Link } from '@inertiajs/vue3';
defineProps({
    eyebrow: { type: String, default: '' },
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    linkHref: { type: String, default: '' },
    linkLabel: { type: String, default: 'View all' },
    dark: { type: Boolean, default: false },
});
</script>
<template>
    <div class="mb-7 flex flex-wrap items-end justify-between gap-4">
        <div class="max-w-2xl">
            <p v-if="eyebrow" class="mb-1.5 text-[13px] font-bold uppercase tracking-[0.14em] text-accent-dark">{{ eyebrow }}</p>
            <h2 :class="dark ? 'text-white' : ''">{{ title }}</h2>
            <p v-if="subtitle" class="mt-2 text-[15px]" :class="dark ? 'text-primary-light' : ''">{{ subtitle }}</p>
        </div>
        <Link v-if="linkHref" :href="linkHref"
            class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl border px-4 text-sm font-semibold transition hover:-translate-y-0.5"
            :class="dark ? 'border-white/30 text-white hover:bg-white/10' : 'border-line bg-white text-primary hover:border-primary'">
            {{ linkLabel }}
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
        </Link>
    </div>
</template>
