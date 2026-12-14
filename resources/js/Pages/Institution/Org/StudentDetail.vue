<script setup>
import { inject } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import InstitutionLayout from '@/Layouts/InstitutionLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import StatCard from '@/Components/StatCard.vue';

defineProps({
    organization: { type: Object, required: true },
    student: { type: Object, required: true },
    enrollments: { type: Array, default: () => [] },
    attempts: { type: Array, default: () => [] },
    attendance: { type: Array, default: () => [] },
});
const route = inject('route');
const fmtDate = (v) => (v ? new Date(v).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
</script>

<template>
    <Head :title="student.name" />
    <InstitutionLayout>
        <PageHeader :title="student.name" :subtitle="student.email">
            <template #actions>
                <Link :href="route('institution.org.students', organization.slug)" class="text-sm font-semibold text-primary">Back to students</Link>
            </template>
        </PageHeader>

        <div class="mb-6 flex flex-wrap gap-2">
            <AppBadge v-for="g in student.groups" :key="g.id">{{ g.name_en }} ({{ g.code }})</AppBadge>
            <span v-if="!student.groups.length" class="text-sm text-body">Not in any group yet.</span>
        </div>

        <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
            <StatCard label="Average score" :value="student.avg_score !== null ? `${student.avg_score}%` : 'No attempts'" />
            <StatCard label="Test attempts" :value="student.attempts" />
            <StatCard label="Course progress" :value="student.progress_percent !== null ? `${student.progress_percent}%` : 'No courses'" />
            <StatCard label="Attendance" :value="student.attendance_percent !== null ? `${student.attendance_percent}%` : 'No records'" />
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <AppCard>
                <template #header><h3>Courses in this institution</h3></template>
                <ul v-if="enrollments.length" class="divide-y divide-line">
                    <li v-for="e in enrollments" :key="e.id" class="flex items-center justify-between gap-3 py-3">
                        <div>
                            <p class="text-sm font-semibold text-heading">{{ e.course?.title_en }}</p>
                            <p class="text-sm capitalize text-body">{{ e.status }} · source: {{ e.source }}</p>
                        </div>
                        <AppBadge variant="neutral">{{ e.progress_percent }}%</AppBadge>
                    </li>
                </ul>
                <AppEmptyState v-else title="No institution courses" description="Assign a course to this student's group or the whole institution." />
            </AppCard>

            <AppCard>
                <template #header><h3>Recent test results</h3></template>
                <ul v-if="attempts.length" class="divide-y divide-line">
                    <li v-for="a in attempts" :key="a.id" class="flex items-center justify-between gap-3 py-3">
                        <div>
                            <p class="text-sm font-semibold text-heading">{{ a.test?.title_en }}</p>
                            <p class="text-sm text-body">{{ fmtDate(a.submitted_at) }} · {{ a.status }}</p>
                        </div>
                        <AppBadge :variant="a.passed ? 'success' : 'neutral'">
                            {{ a.percentage !== null ? `${a.percentage}%` : '—' }}
                        </AppBadge>
                    </li>
                </ul>
                <AppEmptyState v-else title="No test results yet" description="Results from this institution's tests will appear here." />
            </AppCard>
        </div>

        <AppCard class="mt-6">
            <template #header><h3>Attendance</h3></template>
            <ul v-if="attendance.length" class="divide-y divide-line">
                <li v-for="record in attendance" :key="record.id" class="flex items-center justify-between gap-3 py-3">
                    <div>
                        <p class="text-sm font-semibold text-heading">{{ record.session?.title }}</p>
                        <p class="text-sm text-body">{{ fmtDate(record.session?.session_date) }}</p>
                    </div>
                    <AppBadge :variant="['present', 'late'].includes(record.status) ? 'success' : 'accent'" class="capitalize">
                        {{ record.status }}
                    </AppBadge>
                </li>
            </ul>
            <AppEmptyState v-else title="No attendance records" description="Attendance marked for this student will appear here." />
        </AppCard>
    </InstitutionLayout>
</template>
