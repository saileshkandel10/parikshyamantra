<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import StatCard from '@/Components/StatCard.vue';
const props = defineProps({ summary: Object, overallAccuracy: Number, scoreTrend: Array, subjectPerformance: Array, difficultyPerformance: Array });
const maxTrend = computed(() => Math.max(100, ...props.scoreTrend.map(p => p.percentage ?? 0)));
</script>
<template>
    <Head title="Performance analytics" />
    <StudentLayout>
        <PageHeader title="Performance analytics" subtitle="Computed from your real submitted attempts." />
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <StatCard label="Tests attempted" :value="summary.tests_attempted" />
            <StatCard label="Average score" :value="summary.average_score === null ? '—' : `${summary.average_score}%`" />
            <StatCard label="Overall accuracy" :value="overallAccuracy === null ? '—' : `${overallAccuracy}%`" note="Correct / attempted questions" />
            <StatCard label="Learning progress" :value="`${summary.learning_progress}%`" :note="`${summary.completed_lessons}/${summary.total_lessons} lessons`" />
        </div>

        <AppEmptyState v-if="!scoreTrend.length" class="mt-8" title="No attempts yet"
            description="Your score trend, subject performance and difficulty analysis appear after your first submitted test." />

        <template v-else>
            <AppCard class="mt-8">
                <h2 class="mb-4 text-xl">Score trend</h2>
                <div class="flex h-44 items-end gap-2 overflow-x-auto pb-1">
                    <div v-for="p in scoreTrend" :key="p.attempt_id" class="flex min-w-10 flex-1 flex-col items-center gap-1">
                        <span class="text-[12px] font-semibold text-heading">{{ p.percentage }}%</span>
                        <div class="w-full max-w-12 rounded-t-lg bg-primary" :style="{ height: `${Math.max(4, (p.percentage / maxTrend) * 120)}px` }" :title="p.test" />
                        <span class="max-w-16 truncate text-[11px]">{{ p.test }}</span>
                    </div>
                </div>
            </AppCard>

            <div class="mt-6 grid gap-5 lg:grid-cols-2">
                <AppCard>
                    <h2 class="mb-4 text-xl">Subject performance</h2>
                    <p v-if="!subjectPerformance.length" class="text-sm">No subject data yet.</p>
                    <ul v-else class="space-y-4">
                        <li v-for="s in subjectPerformance" :key="s.key">
                            <div class="flex justify-between gap-2 text-sm">
                                <span class="font-medium text-heading">{{ s.label }}</span>
                                <span>{{ s.accuracy === null ? '—' : `${s.accuracy}%` }} · {{ s.correct }}/{{ s.attempted }} correct</span>
                            </div>
                            <div class="mt-1 h-2.5 overflow-hidden rounded-full bg-primary-light/50">
                                <div class="h-full bg-primary" :style="{ width: `${s.accuracy ?? 0}%` }" />
                            </div>
                            <p class="mt-0.5 text-[12px]">{{ s.obtained }}/{{ s.marks }} marks · {{ s.unattempted }} unattempted</p>
                        </li>
                    </ul>
                </AppCard>
                <AppCard>
                    <h2 class="mb-4 text-xl">Difficulty performance</h2>
                    <p v-if="!difficultyPerformance.length" class="text-sm">No difficulty data yet.</p>
                    <ul v-else class="space-y-4">
                        <li v-for="d in difficultyPerformance" :key="d.key">
                            <div class="flex justify-between gap-2 text-sm">
                                <span class="font-medium capitalize text-heading">{{ d.label }}</span>
                                <span>{{ d.accuracy === null ? '—' : `${d.accuracy}%` }} · {{ d.correct }}/{{ d.attempted }} correct</span>
                            </div>
                            <div class="mt-1 h-2.5 overflow-hidden rounded-full bg-primary-light/50">
                                <div class="h-full bg-accent" :style="{ width: `${d.accuracy ?? 0}%` }" />
                            </div>
                        </li>
                    </ul>
                </AppCard>
            </div>
        </template>
    </StudentLayout>
</template>
