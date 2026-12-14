<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import Seo from '@/Components/Seo.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
defineProps({ notice: Object, seo: Object });
</script>
<template>
    <Seo :seo="seo" />
    <PublicLayout>
        <article class="mx-auto w-full max-w-4xl px-4 py-12 sm:px-6 lg:px-8">
            <div class="flex flex-wrap gap-2">
                <AppBadge class="capitalize">{{ notice.type.replace('_', ' ') }}</AppBadge>
                <AppBadge v-if="notice.is_pinned" variant="accent">Pinned</AppBadge>
            </div>
            <h1 class="mt-3">{{ notice.title_en }}</h1>
            <p v-if="notice.title_ne" class="mt-1 text-lg">{{ notice.title_ne }}</p>
            <div class="mt-6 space-y-4 leading-relaxed" v-html="notice.body_en" />
            <div v-if="notice.body_ne" class="mt-8 space-y-4 border-t border-line pt-6 leading-relaxed" v-html="notice.body_ne" />
            <AppButton v-if="notice.has_attachment" :href="`/notices/${notice.slug}/attachment`" class="mt-8">
                Download attachment{{ notice.attachment_name ? ` (${notice.attachment_name})` : '' }}
            </AppButton>
        </article>
    </PublicLayout>
</template>
