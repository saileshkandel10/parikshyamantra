<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    href: { type: String, default: '/' },
    light: { type: Boolean, default: false },
    compact: { type: Boolean, default: false },
});
</script>

<template>
    <Link :href="href" class="inline-flex min-h-[44px] items-center gap-2.5" aria-label="ParikshyaMantra home">
        <svg width="36" height="36" viewBox="0 0 36 36" fill="none" aria-hidden="true" class="shrink-0">
            <rect width="36" height="36" rx="9" fill="#5A4BDA" />
            <path d="M12 25V11h6.2a5 5 0 0 1 0 10H15" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
            <circle cx="25.5" cy="24.5" r="2.6" fill="#FF6D0A" />
        </svg>
        <span v-if="!compact" class="leading-tight">
            <span class="block text-[17px] font-bold" :class="light ? 'text-white' : 'text-heading'">
                Parikshya<span class="text-accent">Mantra</span>
            </span>
            <span class="block text-[12px] font-medium" :class="light ? 'text-primary-light' : 'text-body'">परीक्षा मन्त्र</span>
        </span>
    </Link>
</template>
