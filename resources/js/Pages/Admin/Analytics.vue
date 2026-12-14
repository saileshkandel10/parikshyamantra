<script setup>
import { computed, inject } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import StatCard from '@/Components/StatCard.vue';
import LineChart from '@/Components/LineChart.vue';

const props = defineProps({ analytics: Object, canRevenue: Boolean, range: String });
const route = inject('route');
const a = computed(() => props.analytics);
const pct = (v) => (v === null || v === undefined ? '—' : `${v}%`);
function setRange(r) { router.get(route('admin.analytics'), { range: r }, { preserveScroll: true }); }
</script>
<template>
    <Head title="Platform analytics" />
    <AdminLayout>
        <PageHeader icon="chart-line" title="Platform analytics" subtitle="Real platform data — users, learning, exams, teachers and institutions.">
            <template #actions>
                <div class="flex flex-wrap gap-2">
                    <button v-for="r in [['7','7 days'],['30','30 days'],['90','90 days']]" :key="r[0]"
                        class="rounded-lg px-3 py-1.5 text-sm font-semibold"
                        :class="range === r[0] ? 'bg-primary text-white' : 'bg-surface text-heading'"
                        @click="setRange(r[0])">{{ r[1] }}</button>
                    <a :href="route('admin.analytics.export', { range })" class="rounded-lg bg-surface px-3 py-1.5 text-sm font-semibold text-heading">Export CSV</a>
                </div>
            </template>
        </PageHeader>
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <StatCard label="Users" :value="a.summary.users" :note="`${a.summary.new_users} new in period`" />
            <StatCard label="Active users" :value="`DAU ${a.summary.dau}`" :note="`WAU ${a.summary.wau} · MAU ${a.summary.mau}`" />
            <StatCard label="Exam attempts" :value="a.summary.attempts"
                :note="`Completion ${pct(a.summary.exam_completion_rate)} · avg ${pct(a.summary.avg_score)}`" />
            <StatCard label="Courses / enrollments" :value="`${a.summary.courses} / ${a.summary.enrollments}`" />
            <StatCard v-if="canRevenue && a.revenue" label="Revenue (period)" :value="`NPR ${a.revenue.total}`"
                :note="`${a.revenue.orders} paid orders · commission NPR ${a.revenue.platform_commission}`" />
            <StatCard label="Institutions" :value="a.summary.institutions" />
        </div>

        <div class="mt-6 grid gap-5 lg:grid-cols-2">
            <AppCard><h2 class="mb-3 text-xl">Registrations</h2>
                <LineChart :points="a.registrations_trend.map(p => ({ label: p.date.slice(5), value: p.count }))" /></AppCard>
            <AppCard><h2 class="mb-3 text-xl">Exam participation</h2>
                <LineChart :points="a.attempts_trend.map(p => ({ label: p.date.slice(5), value: p.count, secondary: p.avg_score }))" />
                <p class="mt-2 text-xs text-body">Solid: attempts/day · Dashed: average score %</p></AppCard>
            <AppCard v-if="canRevenue && a.revenue"><h2 class="mb-3 text-xl">Revenue trend</h2>
                <LineChart :points="a.revenue.trend.map(p => ({ label: p.date.slice(5), value: p.total }))" suffix=" NPR" />
                <ul class="mt-3 space-y-1 text-sm">
                    <li v-for="t in a.revenue.by_product_type" :key="t.type" class="flex justify-between">
                        <span class="capitalize">{{ t.type.replaceAll('_', ' ') }} ({{ t.count }})</span><strong>NPR {{ t.total }}</strong></li>
                </ul></AppCard>
            <AppCard :padded="false">
                <template #header><h3>Top courses</h3></template>
                <div class="overflow-x-auto"><table class="w-full min-w-[420px] text-left text-sm">
                    <thead><tr class="border-b border-line"><th class="px-5 py-3">Course</th><th>Enrollments</th><th>Sales</th><th>Avg progress</th></tr></thead>
                    <tbody>
                        <tr v-for="c in a.top_courses" :key="c.id" class="border-b border-line last:border-0">
                            <td class="px-5 py-3 font-medium text-heading">{{ c.title }}</td>
                            <td>{{ c.enrollments }}</td><td>{{ c.sales }}</td><td>{{ pct(c.avg_progress) }}</td></tr>
                        <tr v-if="!a.top_courses.length"><td colspan="4" class="px-5 py-4">No courses yet.</td></tr>
                    </tbody></table></div>
            </AppCard>
        </div>

        <div class="mt-6 grid gap-5 lg:grid-cols-2">
            <AppCard :padded="false">
                <template #header><h3>Teacher performance</h3></template>
                <div class="overflow-x-auto"><table class="w-full min-w-[460px] text-left text-sm">
                    <thead><tr class="border-b border-line"><th class="px-5 py-3">Teacher</th><th>Courses</th><th>Enrollments</th><th>Avg progress</th><th v-if="canRevenue">Earnings</th></tr></thead>
                    <tbody>
                        <tr v-for="t in a.teachers" :key="t.id" class="border-b border-line last:border-0">
                            <td class="px-5 py-3 font-medium text-heading">{{ t.name }}</td>
                            <td>{{ t.courses }}</td><td>{{ t.enrollments }}</td><td>{{ pct(t.avg_progress) }}</td>
                            <td v-if="canRevenue">NPR {{ t.earnings }}</td></tr>
                        <tr v-if="!a.teachers.length"><td colspan="5" class="px-5 py-4">No teachers with courses yet.</td></tr>
                    </tbody></table></div>
            </AppCard>
            <AppCard :padded="false">
                <template #header><h3>Institutional activity</h3></template>
                <div class="overflow-x-auto"><table class="w-full min-w-[460px] text-left text-sm">
                    <thead><tr class="border-b border-line"><th class="px-5 py-3">Institution</th><th>Students</th><th>Teachers</th><th>Groups</th><th>Subscription</th></tr></thead>
                    <tbody>
                        <tr v-for="o in a.institutions" :key="o.id" class="border-b border-line last:border-0">
                            <td class="px-5 py-3 font-medium text-heading">{{ o.name }}</td>
                            <td>{{ o.students }}</td><td>{{ o.teachers }}</td><td>{{ o.groups }}</td>
                            <td class="capitalize">{{ o.subscription ?? '—' }}</td></tr>
                        <tr v-if="!a.institutions.length"><td colspan="5" class="px-5 py-4">No institutions yet.</td></tr>
                    </tbody></table></div>
            </AppCard>
        </div>
    </AdminLayout>
</template>
