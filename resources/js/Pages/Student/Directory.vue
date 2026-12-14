<script setup>
import { inject } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
defineProps({ categories: Array });
const route = inject('route');
function setGoal(payload) { router.post(route('student.goals.store'), payload, { preserveScroll: true }); }
</script>
<template>
    <Head title="Exam directory" />
    <StudentLayout>
        <PageHeader title="Exam directory" subtitle="Browse examination categories and set goals to personalise your portal." />
        <AppEmptyState v-if="!categories.length" title="No categories yet" description="Examination categories will appear here." />
        <div v-else class="space-y-5">
            <AppCard v-for="c in categories" :key="c.id">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-xl">{{ c.name_en }}</h2>
                        <p class="text-sm">{{ c.name_ne }}</p>
                    </div>
                    <AppBadge v-if="c.is_goal" variant="accent">Your goal</AppBadge>
                    <AppButton v-else size="sm" variant="outline" @click="setGoal({ examination_category_id: c.id })">Set as goal</AppButton>
                </div>
                <div v-if="c.children.length" class="mt-3 flex flex-wrap gap-2">
                    <AppBadge v-for="ch in c.children" :key="ch.id" variant="neutral">{{ ch.name_en }}</AppBadge>
                </div>
                <div v-if="c.examinations.length" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div v-for="e in c.examinations" :key="e.id" class="rounded-2xl border border-line p-4">
                        <Link :href="route('public.examinations.show', e.slug)" class="font-semibold text-heading hover:text-primary">{{ e.name_en }}</Link>
                        <p class="text-sm">{{ e.name_ne }}</p>
                        <p class="mt-1 text-[13px]">{{ e.tests_count }} tests · {{ e.courses_count }} courses</p>
                        <div class="mt-3">
                            <AppBadge v-if="e.is_goal" variant="accent">Your goal</AppBadge>
                            <AppButton v-else size="sm" variant="outline" @click="setGoal({ examination_id: e.id })">Set as goal</AppButton>
                        </div>
                    </div>
                </div>
                <p v-else class="mt-3 text-sm">No examinations in this category yet.</p>
            </AppCard>
        </div>
    </StudentLayout>
</template>
