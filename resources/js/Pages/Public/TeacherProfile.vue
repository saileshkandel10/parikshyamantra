<script setup>
import { inject } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
defineProps({ teacher: Object, courses: Array });
const route = inject('route');
const fmtPrice = (c) => c.access_type === 'free' ? 'Free'
    : `${c.currency} ${Number(c.price).toLocaleString('en-IN')}`;
</script>
<template>
    <Head :title="teacher.name" />
    <PublicLayout>
        <section class="mx-auto max-w-5xl px-4 py-10 sm:px-6">
            <div class="flex flex-wrap items-start gap-5">
                <div class="flex h-20 w-20 items-center justify-center rounded-2xl bg-primary text-3xl font-bold text-white">
                    {{ teacher.name.slice(0, 1) }}</div>
                <div class="min-w-0 flex-1">
                    <h1>{{ teacher.name }}</h1>
                    <p v-if="teacher.headline_en" class="mt-1 text-lg">{{ teacher.headline_en }}</p>
                    <p v-if="teacher.headline_ne" class="text-sm">{{ teacher.headline_ne }}</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <AppBadge class="capitalize">{{ teacher.teacher_type.replaceAll('_',' ') }}</AppBadge>
                        <AppBadge variant="success">Verified teacher</AppBadge>
                        <AppBadge v-if="teacher.qualification" variant="neutral">{{ teacher.qualification }}</AppBadge>
                        <AppBadge v-if="teacher.experience_years" variant="neutral">{{ teacher.experience_years }} years experience</AppBadge>
                    </div>
                </div>
            </div>
            <div v-if="teacher.intro_embed_url" class="mt-8 aspect-video overflow-hidden rounded-2xl bg-heading">
                <iframe :src="teacher.intro_embed_url" class="h-full w-full" title="Teacher introduction"
                    allow="accelerometer; autoplay; encrypted-media; picture-in-picture" allowfullscreen loading="lazy" />
            </div>
            <AppCard v-if="teacher.bio_en || teacher.bio_ne" class="mt-8">
                <h2 class="mb-3 text-xl">About</h2>
                <p v-if="teacher.bio_en" class="whitespace-pre-line">{{ teacher.bio_en }}</p>
                <p v-if="teacher.bio_ne" class="mt-3 whitespace-pre-line text-sm">{{ teacher.bio_ne }}</p>
                <div v-if="teacher.social_links?.facebook || teacher.social_links?.youtube" class="mt-4 flex gap-2">
                    <AppButton v-if="teacher.social_links.facebook" size="sm" variant="outline" :href="teacher.social_links.facebook">Facebook</AppButton>
                    <AppButton v-if="teacher.social_links.youtube" size="sm" variant="outline" :href="teacher.social_links.youtube">YouTube</AppButton>
                </div>
            </AppCard>
            <section v-if="teacher.subjects.length || teacher.categories.length" class="mt-8">
                <h2 class="mb-3 text-xl">Specializations</h2>
                <div class="flex flex-wrap gap-2">
                    <AppBadge v-for="s in teacher.subjects" :key="'s'+s.id">{{ s.name_en }}</AppBadge>
                    <AppBadge v-for="c in teacher.categories" :key="'c'+c.id" variant="neutral">{{ c.name_en }}</AppBadge>
                </div>
            </section>
            <section class="mt-10">
                <h2 class="mb-4 text-xl">Published courses</h2>
                <AppEmptyState v-if="!courses.length" title="No published courses yet" />
                <div v-else class="grid gap-4 sm:grid-cols-2">
                    <AppCard v-for="c in courses" :key="c.id">
                        <p class="font-semibold text-heading">{{ c.title_en }}</p>
                        <p class="mt-3 text-sm">{{ c.lessons_count }} lesson(s) · {{ c.enrollments_count }} student(s) · {{ fmtPrice(c) }}</p>
                        <AppButton class="mt-4" size="sm" variant="outline" :href="route('student.courses.show', c.id)">View course</AppButton>
                    </AppCard>
                </div>
            </section>
        </section>
    </PublicLayout>
</template>
