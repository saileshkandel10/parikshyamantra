<script setup>
import { computed, inject } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppIcon from '@/Components/AppIcon.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import StatCard from '@/Components/StatCard.vue';
import LineChart from '@/Components/LineChart.vue';
import AppBadge from '@/Components/AppBadge.vue';

const props = defineProps({
    summary: Object, overallAccuracy: Number, scoreTrend: Array,
    subjectPerformance: Array, difficultyPerformance: Array,
    detailed: { type: Object, default: () => ({}) },
    revisionDue: { type: Array, default: () => [] },
    recommendations: { type: Object, default: () => ({}) },
    range: { type: String, default: 'all' },
});
const route = inject('route');
const d = computed(() => props.detailed ?? {});
const pct = (v) => (v === null || v === undefined ? '—' : `${v}%`);
const trendPoints = computed(() => (d.value.trend ?? []).map(t => ({
    label: (t.submitted_at ?? '').slice(5, 10), value: t.percentage, secondary: t.rolling_avg,
})));
const heatWeeks = computed(() => {
    const days = d.value.consistency?.heatmap ?? [];
    const weeks = [];
    for (let i = 0; i < days.length; i += 7) weeks.push(days.slice(i, i + 7));
    return weeks;
});
function setRange(r) { router.get(route('student.analytics'), { range: r }, { preserveScroll: true }); }
</script>
<template>
    <Head title="Performance analytics" />
    <StudentLayout>
        <PageHeader icon="chart-line" title="Performance analytics" subtitle="Computed from your real submitted attempts and learning activity.">
            <template #actions>
                <div class="flex flex-wrap gap-2">
                    <button v-for="r in [['7','7 days'],['30','30 days'],['90','90 days'],['all','All time']]" :key="r[0]"
                        class="rounded-lg px-3 py-1.5 text-sm font-semibold"
                        :class="range === r[0] ? 'bg-primary text-white' : 'bg-surface text-heading'"
                        @click="setRange(r[0])">{{ r[1] }}</button>
                    <a :href="route('student.analytics.export', { range })" class="rounded-lg bg-surface px-3 py-1.5 text-sm font-semibold text-heading">Export CSV</a>
                </div>
            </template>
        </PageHeader>

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <StatCard label="Tests attempted" :value="d.totals?.attempts ?? summary.tests_attempted" />
            <StatCard label="Average score" :value="pct(summary.average_score)" />
            <StatCard label="Accuracy" :value="pct(d.totals?.accuracy ?? overallAccuracy)" note="Correct / attempted questions" />
            <StatCard label="Consistency" :value="pct(d.consistency?.consistency_score)"
                :note="`${d.consistency?.active_days_per_week ?? 0} active days/week · ${summary.study_streak}-day streak`" />
            <StatCard label="Avg time / question" :value="d.time?.avg_seconds ? `${d.time.avg_seconds}s` : '—'"
                :note="d.time?.timed_questions ? `${d.time.timed_questions} timed questions` : 'Appears after timed attempts'" />
            <StatCard label="Negative-mark loss" :value="d.negative_mark_loss ?? 0" note="Marks lost to negative marking" />
            <StatCard label="Improvement" :value="d.improvement?.change === null || d.improvement?.change === undefined ? '—' : `${d.improvement.change > 0 ? '+' : ''}${d.improvement.change}%`"
                :note="`First ${pct(d.improvement?.first_avg)} → recent ${pct(d.improvement?.recent_avg)}`" />
            <StatCard label="Learning progress" :value="`${summary.learning_progress}%`" :note="`${summary.completed_lessons}/${summary.total_lessons} lessons`" />
        </div>

        <AppEmptyState v-if="!trendPoints.length" class="mt-8" title="No attempts in this period"
            description="Your trends, subject/topic accuracy and time analysis appear after submitted tests." />
        <template v-else>
            <AppCard class="mt-8">
                <h2 class="mb-1 text-xl">Score trend</h2>
                <p class="mb-3 text-xs text-body">Solid: score % · Dashed: rolling average (last 5)</p>
                <LineChart :points="trendPoints" :max="100" suffix="%" />
            </AppCard>

            <div class="mt-6 grid gap-5 lg:grid-cols-2">
                <AppCard>
                    <h2 class="mb-4 text-xl">Subject-wise accuracy</h2>
                    <p v-if="!d.subjects?.length" class="text-sm">No subject data yet.</p>
                    <ul v-else class="space-y-4">
                        <li v-for="s in d.subjects" :key="s.key">
                            <div class="flex justify-between gap-2 text-sm">
                                <span class="font-medium text-heading">{{ s.label }}
                                    <span v-if="s.trend !== null" :class="s.trend >= 0 ? 'text-green-600' : 'text-red-600'">
                                        <AppIcon :name="s.trend >= 0 ? 'arrow-up' : 'arrow-down'" class="inline h-3.5 w-3.5 align-[-2px]" /> {{ Math.abs(s.trend) }}%</span></span>
                                <span>{{ pct(s.accuracy) }} · {{ s.correct }}/{{ s.attempted }}</span>
                            </div>
                            <div class="mt-1 h-2.5 overflow-hidden rounded-full bg-primary-light/50">
                                <div class="h-full bg-primary" :style="{ width: `${s.accuracy ?? 0}%` }" />
                            </div>
                            <p class="mt-0.5 text-[12px]">{{ s.obtained }}/{{ s.marks }} marks · {{ s.unattempted }} unattempted
                                <span v-if="s.avg_time_seconds"> · avg {{ s.avg_time_seconds }}s/question</span>
                                <span v-if="s.negative_loss"> · −{{ s.negative_loss }} negative</span></p>
                        </li>
                    </ul>
                </AppCard>

                <AppCard>
                    <h2 class="mb-4 text-xl">Weak topics</h2>
                    <p v-if="!d.weak_topics?.length" class="text-sm">No weak topics detected (need 3+ attempted questions per topic below 75%).</p>
                    <ul v-else class="space-y-3">
                        <li v-for="t in d.weak_topics" :key="t.topic_id" class="flex items-center justify-between gap-2 text-sm">
                            <span><span class="font-medium text-heading">{{ t.label }}</span>
                                <span class="text-body"> · {{ t.subject }}</span>
                                <AppBadge :variant="t.severity === 'critical' ? 'accent' : 'secondary'">{{ t.severity }}</AppBadge></span>
                            <span>{{ pct(t.accuracy) }} ({{ t.correct }}/{{ t.attempted }})
                                <span v-if="t.trend !== null" :class="t.trend >= 0 ? 'text-green-600' : 'text-red-600'">
                                    <AppIcon :name="t.trend >= 0 ? 'arrow-up' : 'arrow-down'" class="inline h-3.5 w-3.5 align-[-2px]" />{{ Math.abs(t.trend) }}</span></span>
                        </li>
                    </ul>
                    <h3 class="mb-2 mt-6 font-semibold text-heading">Difficulty accuracy</h3>
                    <ul class="space-y-2 text-sm">
                        <li v-for="x in d.difficulty" :key="x.key" class="flex justify-between">
                            <span class="capitalize">{{ x.label }}</span>
                            <span>{{ pct(x.accuracy) }} · {{ x.correct }}/{{ x.attempted }}
                                <span v-if="x.avg_time_seconds">· {{ x.avg_time_seconds }}s avg</span></span>
                        </li>
                    </ul>
                </AppCard>
            </div>

            <div class="mt-6 grid gap-5 lg:grid-cols-2">
                <AppCard>
                    <h2 class="mb-4 text-xl">Time per question</h2>
                    <template v-if="d.time?.timed_questions">
                        <ul class="space-y-2 text-sm">
                            <li class="flex justify-between"><span>Average</span><strong>{{ d.time.avg_seconds }}s</strong></li>
                            <li class="flex justify-between"><span>On correct answers</span><strong>{{ d.time.avg_correct_seconds ?? '—' }}s</strong></li>
                            <li class="flex justify-between"><span>On incorrect answers</span><strong>{{ d.time.avg_incorrect_seconds ?? '—' }}s</strong></li>
                            <li class="flex justify-between"><span>Fastest / slowest</span><strong>{{ d.time.fastest_seconds }}s / {{ d.time.slowest_seconds }}s</strong></li>
                        </ul>
                        <p v-if="d.time.insight" class="mt-3 rounded-xl bg-surface p-3 text-sm">{{ d.time.insight }}</p>
                    </template>
                    <p v-else class="text-sm">Time tracking starts with your next attempt — per-question active seconds are recorded while you answer.</p>
                </AppCard>

                <AppCard>
                    <h2 class="mb-4 text-xl">Study consistency (12 weeks)</h2>
                    <div class="flex gap-1 overflow-x-auto pb-1">
                        <div v-for="(week, wi) in heatWeeks" :key="wi" class="flex flex-col gap-1">
                            <span v-for="day in week" :key="day.date" :title="day.date"
                                class="h-3.5 w-3.5 rounded-sm" :class="day.active ? 'bg-primary' : 'bg-primary-light/40'" />
                        </div>
                    </div>
                    <p class="mt-3 text-sm">{{ d.consistency?.active_days_last_28 }} active days in the last 28 ·
                        consistency score {{ pct(d.consistency?.consistency_score) }}</p>
                    <h3 class="mb-2 mt-5 font-semibold text-heading">Revision due (spaced repetition)</h3>
                    <p v-if="!revisionDue.length" class="text-sm">Nothing due for revision right now.</p>
                    <ul v-else class="space-y-1.5 text-sm">
                        <li v-for="t in revisionDue.slice(0, 5)" :key="t.topic_id">
                            {{ t.topic }} <span class="text-body">({{ t.subject }}, {{ t.accuracy }}%, {{ t.days_overdue }}d overdue)</span>
                        </li>
                    </ul>
                </AppCard>
            </div>

            <AppCard class="mt-6">
                <h2 class="mb-4 text-xl">Topic-wise accuracy</h2>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[560px] text-left text-sm">
                        <thead><tr class="border-b border-line"><th class="py-2">Topic</th><th>Subject</th><th>Accuracy</th><th>Correct</th><th>Avg time</th><th>Trend</th></tr></thead>
                        <tbody>
                            <tr v-for="t in d.topics" :key="t.topic_id" class="border-b border-line last:border-0">
                                <td class="py-2 font-medium text-heading">{{ t.label }}</td><td>{{ t.subject ?? '—' }}</td>
                                <td>{{ pct(t.accuracy) }}</td><td>{{ t.correct }}/{{ t.attempted }}</td>
                                <td>{{ t.avg_time_seconds ? `${t.avg_time_seconds}s` : '—' }}</td>
                                <td>{{ t.trend === null ? '—' : `${t.trend > 0 ? '+' : ''}${t.trend}%` }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </AppCard>
        </template>

        <AppCard v-if="recommendations.tests?.length || recommendations.materials?.length || recommendations.courses?.length" class="mt-6">
            <h2 class="mb-3 text-xl">Recommended for you</h2>
            <div class="grid gap-4 md:grid-cols-3 text-sm">
                <div v-for="group in [['tests','Tests'],['materials','Materials'],['courses','Courses']]" :key="group[0]">
                    <h3 class="mb-2 font-semibold text-heading">{{ group[1] }}</h3>
                    <ul class="space-y-1.5">
                        <li v-for="item in recommendations[group[0]]" :key="item.title">
                            <Link :href="item.url" class="font-medium text-primary">{{ item.title }}</Link>
                            <span v-if="item.reason" class="block text-xs text-body">{{ item.reason }}</span>
                        </li>
                    </ul>
                </div>
            </div>
        </AppCard>
    </StudentLayout>
</template>
