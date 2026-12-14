<script setup>
import { inject } from 'vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import BookmarkButton from '@/Components/Student/BookmarkButton.vue';
defineProps({ material: Object });
const route = inject('route');
</script>
<template>
    <AppCard>
        <div class="flex flex-wrap items-center gap-2">
            <AppBadge class="uppercase">{{ material.material_type }}</AppBadge>
            <AppBadge v-if="material.access === 'paid'" variant="accent">Paid</AppBadge>
            <AppBadge v-else-if="material.access === 'enrolled'" variant="neutral">Enrolled only</AppBadge>
            <AppBadge v-else>Free</AppBadge>
        </div>
        <h3 class="mt-2 text-lg">{{ material.title_en }}</h3>
        <p class="text-sm">{{ material.title_ne }}</p>
        <p v-if="material.reason" class="mt-1 text-[13px] font-medium text-primary">{{ material.reason }}</p>
        <p class="mt-2 line-clamp-2 text-sm">{{ material.description_en }}</p>
        <p class="mt-2 text-[13px]">
            <span v-if="material.subject">{{ material.subject.name_en }}</span>
            <span v-if="material.topic"> · {{ material.topic.name_en }}</span>
            <span v-if="material.examination"> · {{ material.examination.name_en }}</span>
            · {{ material.download_count }} downloads
        </p>
        <div class="mt-3 flex flex-wrap gap-2">
            <AppButton v-if="material.can_download" size="sm" :href="route('student.materials.download', material.id)">Download</AppButton>
            <AppButton v-else size="sm" variant="outline" disabled>
                {{ material.access === 'paid' ? 'Paid — locked' : 'Enroll to download' }}
            </AppButton>
            <BookmarkButton type="study_material" :id="material.id" :bookmarked="material.bookmarked" />
        </div>
    </AppCard>
</template>
