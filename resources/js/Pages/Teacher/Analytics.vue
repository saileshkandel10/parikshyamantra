<script setup>
import { computed, inject } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import StatCard from '@/Components/StatCard.vue';
import LineChart from '@/Components/LineChart.vue';

const props = defineProps({ analytics: Object, range: { type: String, default: 'all' } });
const route = inject('route');
const a = computed(() => props.analytics);
const pct = (v) => (v === null || v === undefined ? '—' : `${v}%`);
function setRange(r) { router.get(route('teacher.analytics'), { range: r }, { preserveScroll: true }); }
</script>
<template>
    <Head title="Teacher analytics" />
    <TeacherLayout>
        <PageHeader icon="chart-line" title="Teacher analytics" subtitle="Your own courses, tests, engagement and earnings only.">
            <template #actions>
                <div class="flex gap-2">
                    <button v-for="r in [['7','7 days'],['30','30 days'],['90','90 days'],['all','All time']]" :key="r[0]"
                        class="rounded-lg px-3 py-1.5 text-sm font-semibold"
                        :class="range === r[0] ? 'bg-primary text-white' : 'bg-surface text-heading'"
                        @click="setRange(r[0])">{{ r[1] }}</button>
                </div>
            </template>
        </PageHeader>
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <StatCard label="Courses" :value="a.summary.courses" />
            <StatCard label="Enrollments" :value="a.summary.enrollments" />
            <StatCard label="Tests / attempts" :value="`${a.summary.tests} / ${a.summary.attempts}`" />
            <StatCard label="Earnings (total)" :value="`NPR ${a.summary.earnings_total}`"
                :note="a.summary.earnings_period !== null ? `NPR ${a.summary.earnings_period} in period` : ''" />
        </div>

        <div class="mt-6 grid gap-5 lg:grid-cols-2">
            <AppCard>
                <h2 class="mb-3 text-xl">Enrollment trend</h2>
                <LineChart :points="a.enrollment_trend.map(p => ({ label: p.date.slice(5), value: p.count }))" />
            </AppCard>
            <AppCard>
                <h2 class="mb-3 text-xl">Earnings trend</h2>
                <LineChart :points="a.earnings_trend.map(p => ({ label: p.date.slice(5), value: p.total }))" suffix=" NPR" />
                <ul v-if="a.earnings_by_course.length" class="mt-3 space-y-1 text-sm">
                    <li v-for="e in a.earnings_by_course" :key="e.course_id" class="flex justify-between">
                        <span>{{ e.course }}</span><strong>NPR {{ e.total }}</strong></li>
                </ul>
            </AppCard>
        </div>

        <AppCard class="mt-6" :padded="false">
            <template #header><h3>Courses</h3></template>
            <div class="overflow-x-auto"><table class="w-full min-w-[640px] text-left text-sm">
                <thead><tr class="border-b border-line"><th class="px-5 py-3">Course</th><th>Status</th><th>Enrollments</th><th>New</th><th>Avg progress</th><th>Completion</th></tr></thead>
                <tbody>
                    <tr v-for="c in a.courses" :key="c.id" class="border-b border-line last:border-0">
                        <td class="px-5 py-3 font-medium text-heading">{{ c.title }}</td><td class="capitalize">{{ c.status }}</td>
                        <td>{{ c.enrollments }}</td><td>{{ c.new_enrollments }}</td>
                        <td>{{ pct(c.avg_progress) }}</td><td>{{ pct(c.completion_rate) }}</td>
                    </tr>
                    <tr v-if="!a.courses.length"><td colspan="6" class="px-5 py-4">No courses yet.</td></tr>
                </tbody></table></div>
        </AppCard>

        <div class="mt-6 grid gap-5 lg:grid-cols-2">
            <AppCard :padded="false">
                <template #header><h3>Test performance</h3></template>
                <div class="overflow-x-auto"><table class="w-full min-w-[420px] text-left text-sm">
                    <thead><tr class="border-b border-line"><th class="px-5 py-3">Test</th><th>Attempts</th><th>Avg</th><th>Pass</th></tr></thead>
                    <tbody>
                        <tr v-for="t in a.tests" :key="t.id" class="border-b border-line last:border-0">
                            <td class="px-5 py-3 font-medium text-heading">{{ t.title }}</td>
                            <td>{{ t.attempts }}</td><td>{{ pct(t.avg_score) }}</td><td>{{ pct(t.pass_rate) }}</td>
                        </tr>
                        <tr v-if="!a.tests.length"><td colspan="4" class="px-5 py-4">No tests yet.</td></tr>
                    </tbody></table></div>
            </AppCard>
            <AppCard>
                <h2 class="mb-3 text-xl">Engagement</h2>
                <ul class="space-y-2 text-sm">
                    <li class="flex justify-between"><span>Lesson completions</span><strong>{{ a.engagement.lesson_completions }}</strong></li>
                    <li class="flex justify-between"><span>Assignment submissions</span><strong>{{ a.engagement.assignment_submissions }}</strong></li>
                    <li class="flex justify-between"><span>Live classes</span><strong>{{ a.engagement.live_classes }}</strong></li>
                    <li class="flex justify-between"><span>Announcements</span><strong>{{ a.engagement.announcements }}</strong></li>
                </ul>
                <h3 class="mb-2 mt-5 font-semibold text-heading">Hardest questions (% correct)</h3>
                <p v-if="!a.question_difficulty.length" class="text-sm">Appears after 3+ answers per question in your tests.</p>
                <ul v-else class="space-y-1.5 text-sm">
                    <li v-for="q in a.question_difficulty" :key="q.question_id" class="flex justify-between">
                        <span>Question #{{ q.question_id }} ({{ q.attempted }} answers)</span>
                        <span>{{ q.percent_correct }}%<span v-if="q.avg_time_seconds"> · {{ q.avg_time_seconds }}s avg</span></span>
                    </li>
                </ul>
            </AppCard>
        </div>
    </TeacherLayout>
</template>
