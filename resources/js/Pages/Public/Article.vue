<script setup>
import { Link } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import Seo from '@/Components/Seo.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
defineProps({ type: String, article: Object, related: Array, share: Object, seo: Object, jsonLd: Object });
</script>
<template>
    <Seo :seo="seo" :json-ld="jsonLd" />
    <PublicLayout>
        <article class="mx-auto w-full max-w-4xl px-4 py-12 sm:px-6 lg:px-8">
            <div class="flex flex-wrap gap-2">
                <AppBadge v-if="article.category">{{ article.category.name_en }}</AppBadge>
                <AppBadge v-if="article.affairs_date" variant="neutral">{{ article.affairs_date }}</AppBadge>
                <AppBadge v-for="t in article.tags || []" :key="t" variant="neutral">{{ t }}</AppBadge>
            </div>
            <h1 class="mt-3">{{ article.title_en }}</h1>
            <p v-if="article.title_ne" class="mt-1 text-lg">{{ article.title_ne }}</p>
            <p class="mt-2 text-sm">By {{ article.author?.name || 'ParikshyaMantra' }} · {{ article.views }} views</p>
            <img v-if="article.cover_url" :src="article.cover_url" :alt="article.cover_alt || ''" class="mt-6 w-full rounded-2xl object-cover" />
            <div class="mt-6 space-y-4 leading-relaxed" v-html="article.body_en" />
            <div v-if="article.body_ne" class="mt-8 space-y-4 border-t border-line pt-6 leading-relaxed" v-html="article.body_ne" />
            <div class="mt-8 flex flex-wrap items-center gap-3 border-t border-line pt-5">
                <span class="text-sm font-semibold text-heading">Share:</span>
                <a :href="share.facebook" target="_blank" rel="noopener" class="text-sm font-semibold text-primary">Facebook</a>
                <a :href="share.x" target="_blank" rel="noopener" class="text-sm font-semibold text-primary">X</a>
                <a :href="share.whatsapp" target="_blank" rel="noopener" class="text-sm font-semibold text-primary">WhatsApp</a>
            </div>
            <div v-if="related.length" class="mt-10">
                <h2>Related</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-3">
                    <AppCard v-for="r in related" :key="r.id">
                        <h3 class="text-base"><Link :href="`${type === 'current_affairs' ? '/current-affairs' : '/blog'}/${r.slug}`" class="hover:text-primary">{{ r.title_en }}</Link></h3>
                        <p v-if="r.excerpt_en" class="mt-1 line-clamp-2 text-sm">{{ r.excerpt_en }}</p>
                    </AppCard>
                </div>
            </div>
        </article>
    </PublicLayout>
</template>
