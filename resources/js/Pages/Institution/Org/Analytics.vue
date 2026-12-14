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
    </InstitutionLayout>
</template>
