<script setup>
import { Head } from '@inertiajs/vue3';
const props = defineProps({
    seo: { type: Object, default: () => ({}) },
    jsonLd: { type: Object, default: null },
});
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
        <meta v-if="seo?.og_image" property="og:image" :content="seo.og_image" />
        <meta name="twitter:card" :content="seo?.og_image ? 'summary_large_image' : 'summary'" />
        <meta v-if="seo?.title" name="twitter:title" :content="seo.title" />
        <meta v-if="seo?.description" name="twitter:description" :content="seo.description" />
        <meta v-if="seo?.og_image" name="twitter:image" :content="seo.og_image" />
        <component :is="'script'" v-if="jsonLd" type="application/ld+json">{{ JSON.stringify(jsonLd) }}</component>
        <slot />
    </Head>
</template>
