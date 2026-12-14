<script setup>
import { Head } from '@inertiajs/vue3';
const props = defineProps({
    seo: { type: Object, default: () => ({}) },
    jsonLd: { type: Object, default: null },
});
import { computed } from 'vue';
const ogImage = computed(() => props.seo?.og_image
    || (typeof window !== 'undefined' ? `${window.location.origin}/images/og-image.png` : '/images/og-image.png'));
</script>
<template>
    <Head :title="seo?.title || 'ParikshyaMantra'">
        <meta v-if="seo?.description" name="description" :content="seo.description" />
        <meta v-if="seo?.robots" name="robots" :content="seo.robots" />
        <link v-if="seo?.canonical" rel="canonical" :href="seo.canonical" />
        <meta property="og:type" content="website" />
        <meta v-if="seo?.title" property="og:title" :content="seo.title" />
        <meta v-if="seo?.description" property="og:description" :content="seo.description" />
        <meta v-if="seo?.canonical" property="og:url" :content="seo.canonical" />
        <meta property="og:image" :content="ogImage" />
        <meta name="twitter:card" content="summary_large_image" />
        <meta v-if="seo?.title" name="twitter:title" :content="seo.title" />
        <meta v-if="seo?.description" name="twitter:description" :content="seo.description" />
        <meta name="twitter:image" :content="ogImage" />
        <component :is="'script'" v-if="jsonLd" type="application/ld+json">{{ JSON.stringify(jsonLd) }}</component>
        <slot />
    </Head>
</template>
