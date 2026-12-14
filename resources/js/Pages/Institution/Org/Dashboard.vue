<script setup>
import { inject } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import InstitutionLayout from '@/Layouts/InstitutionLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import StatCard from '@/Components/StatCard.vue';

const props = defineProps({
    organization: { type: Object, required: true },
    stats: { type: Object, required: true },
    subscription: { type: Object, default: null },
    limits: { type: Object, default: null },
    upcomingSchedules: { type: Array, default: () => [] },
    recentStudents: { type: Array, default: () => [] },
    myPermissions: { type: Array, default: () => [] },
});
const route = inject('route');
const slug = props.organization.slug;
const fmtDate = (v) => (v ? new Date(v).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—');
</script>

<template>
    <Head :title="`${organization.name} dashboard`" />
    <InstitutionLayout>
        <PageHeader :title="organization.name" :subtitle="`${organization.district ?? ''} · ${organization.verification_status} institution`">
            <template #actions>
                <AppBadge :variant="organization.verification_status === 'verified' ? 'success' : 'accent'">
                    {{ organization.verification_status }}
                </AppBadge>
            </template>
        </PageHeader>

        <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
            <StatCard label="Students" :value="stats.students" :href="route('institution.org.students', slug)" action="View students" />
            <StatCard label="Teachers" :value="stats.teachers" :href="route('institution.org.teachers', slug)" action="View teachers" />
            <StatCard label="Groups / batches" :value="stats.groups" :href="route('institution.org.groups', slug)" action="View groups" />
            <StatCard label="Assigned courses" :value="stats.courses" :href="route('institution.org.courses', slug)" action="View courses" />
            <StatCard label="Institution tests" :value="stats.tests" :href="route('institution.org.tests', slug)" action="View tests" />
            <StatCard label="Attendance (30 days)" :value="stats.attendance_percent_30d !== null ? `${stats.attendance_percent_30d}%` : 'No records'" :href="route('institution.org.attendance', slug)" action="Attendance" />
            <StatCard label="Average score" :value="stats.avg_score !== null ? `${stats.avg_score}%` : 'No attempts yet'" :href="route('institution.org.analytics', slug)" action="Analytics" />
            <StatCard label="Pending invoices" :value="stats.pending_invoices" :href="route('institution.org.invoices', slug)" action="View invoices" />
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <AppCard>
                <template #header><h3>Subscription</h3></template>
                <div v-if="subscription">
                    <p class="text-sm">
                        <span class="font-semibold text-heading">{{ subscription.plan?.name_en }}</span>
                        · {{ subscription.status }}
                        <span v-if="subscription.ends_at">· until {{ fmtDate(subscription.ends_at) }}</span>
                    </p>
                    <p v-if="limits" class="mt-2 text-sm text-body">
                        Students {{ limits.students_used }}<span v-if="limits.student_limit"> / {{ limits.student_limit }}</span>
                        · Teachers {{ limits.teachers_used }}<span v-if="limits.teacher_limit"> / {{ limits.teacher_limit }}</span>
                    </p>
                    <Link :href="route('institution.org.subscription', slug)" class="mt-3 inline-block text-sm font-semibold text-primary">Manage subscription</Link>
                </div>
                <AppEmptyState v-else title="No active subscription" description="Choose a plan to unlock higher student and teacher limits.">
                    <template #action><Link :href="route('institution.org.subscription', slug)" class="text-sm font-semibold text-primary">View plans</Link></template>
                </AppEmptyState>
            </AppCard>

            <AppCard>
                <template #header><h3>Upcoming schedules</h3></template>
                <ul v-if="upcomingSchedules.length" class="divide-y divide-line">
                    <li v-for="s in upcomingSchedules" :key="s.id" class="py-3">
                        <p class="text-sm font-semibold text-heading">{{ s.title }}</p>
                        <p class="text-sm text-body">{{ fmtDate(s.starts_at) }} · {{ s.mode }}<span v-if="s.venue"> · {{ s.venue }}</span><span v-if="s.group"> · {{ s.group.name_en }}</span></p>
                    </li>
                </ul>
                <AppEmptyState v-else title="No upcoming schedules" description="Create an examination schedule for your groups.">
                    <template #action><Link :href="route('institution.org.schedules', slug)" class="text-sm font-semibold text-primary">Create schedule</Link></template>
                </AppEmptyState>
            </AppCard>
        </div>

        <AppCard class="mt-6">
            <template #header><h3>Recent students</h3></template>
            <ul v-if="recentStudents.length" class="divide-y divide-line">
                <li v-for="s in recentStudents" :key="s.id" class="flex flex-wrap items-center justify-between gap-2 py-3">
                    <div>
                        <p class="text-sm font-semibold text-heading">{{ s.name }}</p>
                        <p class="text-sm text-body">{{ s.email }}</p>
                    </div>
                    <Link :href="route('institution.org.students.show', [slug, s.id])" class="text-sm font-semibold text-primary">View</Link>
                </li>
            </ul>
            <AppEmptyState v-else title="No students yet" description="Add students by email or bulk-import a CSV file.">
                <template #action><Link :href="route('institution.org.students', slug)" class="text-sm font-semibold text-primary">Add students</Link></template>
            </AppEmptyState>
        </AppCard>
    </InstitutionLayout>
</template>
