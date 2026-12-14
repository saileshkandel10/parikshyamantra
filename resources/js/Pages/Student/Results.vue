<script setup>
import { inject } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
defineProps({ attempts: Object });
const route = inject('route');
const fmt = (d) => d ? new Date(d).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
</script>
<template>
    <Head title="Examination results" />
    <StudentLayout>
        <PageHeader title="Examination results" subtitle="All your submitted test attempts." />
        <AppEmptyState v-if="!attempts.data.length" title="No results yet"
            description="Attempt a practice or mock test and your result will appear here.">
            <template #action>
                <Link :href="route('student.mock-tests')" class="font-semibold text-primary">Browse mock tests →</Link>
            </template>
        </AppEmptyState>
        <div v-else class="grid gap-4 md:grid-cols-2">
            <AppCard v-for="a in attempts.data" :key="a.id">
                <div class="flex flex-wrap gap-2">
                    <AppBadge v-if="a.test" class="capitalize">{{ a.test.test_type }}</AppBadge>
                    <AppBadge v-if="a.released && a.passed">Passed</AppBadge>
                    <AppBadge v-else-if="a.released" variant="accent">Not passed</AppBadge>
                    <AppBadge v-else variant="neutral">Result pending</AppBadge>
                </div>
                <Link :href="route('student.attempts.result', a.id)" class="mt-2 block text-lg font-semibold text-heading hover:text-primary">
                    {{ a.test?.title_en ?? 'Test' }}
                </Link>
                <p class="text-sm">{{ fmt(a.submitted_at) }}</p>
                <p v-if="a.released" class="mt-2 text-sm">
                    Score <strong class="text-heading">{{ a.score }}/{{ a.total_marks }}</strong> · {{ a.percentage }}% ·
                    {{ a.correct_count }} correct · {{ a.incorrect_count }} incorrect · {{ a.unattempted_count }} unattempted
                </p>
                <p v-else class="mt-2 text-sm">Your result has not been released yet.</p>
            </AppCard>
        </div>
        <AppPagination :links="attempts.links" class="mt-5" />
    </StudentLayout>
</template>
