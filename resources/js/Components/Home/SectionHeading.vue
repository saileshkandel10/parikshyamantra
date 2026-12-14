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
    <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
        <div class="max-w-2xl">
            <p v-if="eyebrow" class="mb-2.5 flex items-center gap-2.5 text-[12.5px] font-extrabold uppercase tracking-[0.16em]"
                :class="dark ? 'text-accent' : 'text-accent-dark'">
                <span class="h-[3px] w-7 rounded-full bg-accent" aria-hidden="true" />{{ eyebrow }}
            </p>
            <h2 class="tracking-tight" :class="dark ? 'text-white' : ''">{{ title }}</h2>
            <p v-if="subtitle" class="mt-2.5 max-w-xl text-[15px] leading-relaxed" :class="dark ? 'text-primary-light' : ''">{{ subtitle }}</p>
        </div>
        <Link v-if="linkHref" :href="linkHref"
            class="group btn-lift inline-flex min-h-[44px] items-center gap-1.5 rounded-full border px-5 text-sm font-bold shadow-sm hover:shadow-md"
            :class="dark ? 'border-white/30 text-white hover:bg-white/10' : 'border-line bg-white text-primary hover:border-primary'">
            {{ linkLabel }}
            <svg class="arrow-move h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
        </Link>
    </div>
</template>
