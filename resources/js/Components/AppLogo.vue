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
        <!-- User-supplied ParikshyaMantra "P" logo (trimmed, transparent) -->
        <img :src="light ? '/images/logo-white.png' : '/images/logo.png'"
            alt="ParikshyaMantra logo" width="32" height="44"
            class="h-11 w-auto shrink-0 object-contain" />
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
