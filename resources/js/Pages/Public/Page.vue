<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import Seo from '@/Components/Seo.vue';
defineProps({ page: Object, seo: Object });
</script>
<template>
    <Seo :seo="seo" />
    <PublicLayout>
        <section class="mx-auto w-full px-4 py-12 sm:px-6 sm:py-16 lg:px-8" :class="page.template === 'wide' ? 'max-w-7xl' : 'max-w-4xl'">
            <h1>{{ page.title_en }}</h1>
            <p v-if="page.title_ne" class="mt-1 text-lg">{{ page.title_ne }}</p>
            <div class="prose-content mt-6 space-y-4 leading-relaxed" v-html="page.body_en" />
            <div v-if="page.body_ne" class="prose-content mt-8 space-y-4 border-t border-line pt-6 leading-relaxed" v-html="page.body_ne" />
        </section>
    </PublicLayout>
</template>
<style scoped>
.prose-content :deep(h3) { margin-top: 1.25rem; }
.prose-content :deep(ul) { list-style: disc; padding-left: 1.25rem; }
.prose-content :deep(a) { color: var(--color-primary, #5A4BDA); font-weight: 600; }
</style>
