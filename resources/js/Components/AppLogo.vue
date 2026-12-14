<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    href: { type: String, default: '/' },
    light: { type: Boolean, default: false },
    compact: { type: Boolean, default: false },
    // Header on very small screens: icon only, so Login / Sign Up / menu fit.
    hideTextOnMobile: { type: Boolean, default: false },
});
</script>

<template>
    <Link :href="href" class="group inline-flex min-h-[44px] items-center gap-2.5" aria-label="ParikshyaMantra — Learn. Practice. Achieve.">
        <!-- User-supplied ParikshyaMantra "P" logo (trimmed, transparent) -->
        <img :src="light ? '/images/logo-white.png' : '/images/logo.png'"
            alt="ParikshyaMantra logo" width="32" height="44"
            class="h-12 w-auto shrink-0 object-contain transition-transform duration-300 group-hover:scale-[1.04] sm:h-[52px]" />
        <span v-if="!compact" class="leading-tight" :class="hideTextOnMobile ? 'hidden min-[430px]:block' : ''">
            <span class="block text-[19px] font-extrabold tracking-tight" :class="light ? 'text-white' : 'text-heading'">
                Parikshya<span class="text-accent">Mantra</span>
            </span>
            <span class="mt-0.5 block text-[10px] font-bold uppercase tracking-[0.14em]" :class="light ? 'text-primary-light' : 'text-body'">
                Learn. Practice. Achieve.
            </span>
        </span>
    </Link>
</template>
