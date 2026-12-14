<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    href: { type: String, default: '/' },
    light: { type: Boolean, default: false },
    compact: { type: Boolean, default: false },
});
</script>

<template>
    <Link :href="href" class="inline-flex min-h-[44px] items-center gap-2.5" aria-label="ParikshyaMantra — Learn. Practice. Achieve.">
        <!-- Original mark: open book with a rising flame (mantra light of learning) -->
        <svg width="40" height="40" viewBox="0 0 40 40" fill="none" aria-hidden="true" class="shrink-0">
            <rect width="40" height="40" rx="10" fill="#0B2545" />
            <path d="M20 29.5c-2.4-1.9-5.4-2.8-9-2.8V14.2c3.6 0 6.6.9 9 2.8 2.4-1.9 5.4-2.8 9-2.8v12.5c-3.6 0-6.6.9-9 2.8Z" fill="#fff" />
            <path d="M20 29.5V17" stroke="#1557A6" stroke-width="1.8" stroke-linecap="round" />
            <path d="M20 6.2c1.5 1.7 2.3 3 2.3 4.4a2.3 2.3 0 1 1-4.6 0c0-1.4.8-2.7 2.3-4.4Z" fill="#F59E0B" />
        </svg>
        <span v-if="!compact" class="leading-tight">
            <span class="block text-[17px] font-extrabold tracking-tight" :class="light ? 'text-white' : 'text-heading'">
                Parikshya<span class="text-accent">Mantra</span>
            </span>
            <span class="block text-[11px] font-semibold tracking-wide" :class="light ? 'text-primary-light' : 'text-body'">
                Learn. Practice. Achieve.
            </span>
        </span>
    </Link>
</template>
