<script setup>
import { inject } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import InstitutionLayout from '@/Layouts/InstitutionLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import StatCard from '@/Components/StatCard.vue';
import BarBreakdown from '@/Components/BarBreakdown.vue';

const props = defineProps({
    organization: { type: Object, required: true },
    summary: { type: Object, required: true },
    byGroup: { type: Array, default: () => [] },
    byTest: { type: Array, default: () => [] },
    weakTopics: { type: Array, default: () => [] },
    canExport: { type: Boolean, default: false },
    comparative: { type: Object, default: () => ({}) },
});
const route = inject('route');
const slug = props.organization.slug;
const pct = (v) => (v === null || v === undefined ? 'No data yet' : `${v}%`);
</script>

<template>
    <Head :title="`${organization.name} analytics`" />
    <InstitutionLayout>
        <PageHeader title="Performance analytics" subtitle="Real data from this institution only — tests, attendance and course progress.">
            <template v-if="canExport" #actions>
                <Link :href="route('institution.org.reports', slug)" class="text-sm font-semibold text-primary">Export reports</Link>
            </template>
        </PageHeader>

        <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
            <StatCard label="Students" :value="summary.students" />
            <StatCard label="Teachers" :value="summary.teachers" />
            <StatCard label="Test attempts" :value="summary.attempts" />
            <StatCard label="Average score" :value="pct(summary.avg_score)" />
            <StatCard label="Pass rate" :value="pct(summary.pass_rate)" />
            <StatCard label="Attendance (30 days)" :value="pct(summary.attendance_percent_30d)" />
            <StatCard label="Course progress avg" :value="pct(summary.course_progress_avg)" />
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <AppCard :padded="false">
                <template #header><h3>By group / batch</h3></template>
                <div v-if="byGroup.length" class="overflow-x-auto">
                    <table class="w-full min-w-[480px] text-left text-sm">
                        <thead><tr class="border-b border-line text-body">
                            <th class="px-5 py-3 font-semibold">Group</th>
                            <th class="px-5 py-3 font-semibold">Students</th>
                            <th class="px-5 py-3 font-semibold">Avg score</th>
                            <th class="px-5 py-3 font-semibold">Attendance</th>
                        </tr></thead>
                        <tbody>
                            <tr v-for="g in byGroup" :key="g.id" class="border-b border-line last:border-0">
                                <td class="px-5 py-3 font-semibold text-heading">{{ g.name_en }} <span class="font-normal text-body">({{ g.code }})</span></td>
                                <td class="px-5 py-3">{{ g.students }}</td>
                                <td class="px-5 py-3">{{ pct(g.avg_score) }}</td>
                                <td class="px-5 py-3">{{ pct(g.attendance_percent) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="p-5"><AppEmptyState title="No groups yet" description="Group performance appears once batches exist." /></div>
            </AppCard>

            <AppCard>
                <template #header><h3>Weak topics (lowest accuracy)</h3></template>
                <BarBreakdown v-if="weakTopics.length" title="Topic accuracy"
                    :items="weakTopics.map((t) => ({ label: `${t.topic}${t.subject ? ` · ${t.subject}` : ''} (${t.attempted} answers)`, value: t.accuracy }))"
                    />
                <AppEmptyState v-else title="Not enough answers yet" description="Topics with at least 3 answers in institution tests will be ranked here." />
            </AppCard>
        </div>

        <AppCard class="mt-6" :padded="false">
            <template #header><h3>By test</h3></template>
            <div v-if="byTest.length" class="overflow-x-auto">
                <table class="w-full min-w-[480px] text-left text-sm">
                    <thead><tr class="border-b border-line text-body">
                        <th class="px-5 py-3 font-semibold">Test</th>
                        <th class="px-5 py-3 font-semibold">Attempts</th>
                        <th class="px-5 py-3 font-semibold">Average score</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="t in byTest" :key="t.id" class="border-b border-line last:border-0">
                            <td class="px-5 py-3 font-semibold text-heading">{{ t.title_en }}</td>
                            <td class="px-5 py-3">{{ t.attempts }}</td>
                            <td class="px-5 py-3">{{ pct(t.avg_score) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="p-5"><AppEmptyState title="No institution tests yet" description="Create and assign a test to see results here." /></div>
        </AppCard>

        <div v-if="comparative.participation" class="mt-6 grid gap-6 lg:grid-cols-2">
            <AppCard>
                <template #header><h3>Student participation &amp; comparative progress</h3></template>
                <ul class="space-y-2 text-sm">
                    <li class="flex justify-between"><span>Active students (30 days)</span>
                        <strong>{{ comparative.participation.active_students_30d }} / {{ comparative.participation.students }}
                        ({{ pct(comparative.participation.active_percent) }})</strong></li>
                    <li class="flex justify-between"><span>Attempts (30 days)</span><strong>{{ comparative.participation.attempts_30d }}</strong></li>
                    <li class="flex justify-between"><span>Attendance (30 days)</span><strong>{{ pct(comparative.participation.attendance_percent_30d) }}</strong></li>
                    <li class="flex justify-between"><span>Average score — current 30d vs previous 30d</span>
                        <strong>{{ pct(comparative.period_comparison.current_avg) }} vs {{ pct(comparative.period_comparison.previous_avg) }}
                        <span v-if="comparative.period_comparison.change !== null"
                            :class="comparative.period_comparison.change >= 0 ? 'text-green-600' : 'text-red-600'">
                            ({{ comparative.period_comparison.change > 0 ? '+' : '' }}{{ comparative.period_comparison.change }}%)</span></strong></li>
                </ul>
                <h4 class="mb-2 mt-5 font-semibold text-heading">Examination result distribution</h4>
                <BarBreakdown title="Score bands"
                    :items="comparative.score_bands.map(b => ({ label: `${b.band}%`, value: b.count }))" />
            </AppCard>
            <AppCard :padded="false">
                <template #header><h3>Batch ranking (within this institution)</h3></template>
                <div v-if="comparative.group_ranking?.length" class="overflow-x-auto">
                    <table class="w-full min-w-[420px] text-left text-sm">
                        <thead><tr class="border-b border-line"><th class="px-5 py-3">Rank</th><th>Batch</th><th>Avg score</th><th>Attendance</th></tr></thead>
                        <tbody>
                            <tr v-for="g in comparative.group_ranking" :key="g.id" class="border-b border-line last:border-0">
                                <td class="px-5 py-3 font-bold">#{{ g.rank }}</td>
                                <td class="font-medium text-heading">{{ g.name_en }}</td>
                                <td>{{ pct(g.avg_score) }}</td><td>{{ pct(g.attendance_percent) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="p-5"><AppEmptyState title="No batch results yet" description="Ranking appears once batches have submitted attempts." /></div>
            </AppCard>
        </div>
    </InstitutionLayout>
</template>
