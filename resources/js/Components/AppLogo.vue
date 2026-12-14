<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    href: { type: String, default: '/' },
    // White/amber variant for navy backgrounds (footer).
    light: { type: Boolean, default: false },
    // Icon-only (book + flame) for compact spaces.
    compact: { type: Boolean, default: false },
    // Kept for API compatibility; the full logo now fits mobile as-is.
    hideTextOnMobile: { type: Boolean, default: false },
    // Tailwind height classes for the logo image.
    imgClass: { type: String, default: 'h-11 sm:h-[52px]' },
    maxWidthClass: { type: String, default: 'max-w-[150px] sm:max-w-[170px]' },
});

const src = computed(() => (props.compact
    ? '/images/logo-icon.png'
    : props.light
        ? '/images/logo-white.png'
        : '/images/logo.png'));
</script>

<template>
    <Link :href="href" class="group inline-flex min-h-[44px] shrink-0 items-center" aria-label="ParikshyaMantra — Learn. Practice. Achieve.">
        <!-- User-supplied ParikshyaMantra logo: open book, flame, check, परीक्षा मन्त्र -->
        <img :src="src" alt="ParikshyaMantra — परीक्षा मन्त्र"
            :width="compact ? 512 : 720" :height="compact ? 279 : 447"
            class="w-auto shrink-0 object-contain transition-transform duration-300 group-hover:scale-[1.03]"
            :class="[imgClass, maxWidthClass]" />
    </Link>
</template>
