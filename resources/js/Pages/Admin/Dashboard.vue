<script setup>
import { computed, inject } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import StatCard from '@/Components/StatCard.vue';
import BarBreakdown from '@/Components/BarBreakdown.vue';

const props = defineProps({
    stats: { type: Object, required: true },
    breakdowns: { type: Object, default: () => ({}) },
    recent_activity: { type: Array, default: null },
});

const route = inject('route');
const page = usePage();
const user = computed(() => page.props.auth?.user);
const pending = computed(() => props.stats.pending_approvals ?? {});

const cards = computed(() => [
    { label: 'Total students', value: props.stats.students, href: route('admin.users.index', { role: 'Student' }), action: 'View students' },
    { label: 'Total teachers', value: props.stats.teachers, href: route('admin.users.index'), action: 'View users' },
    { label: 'Total institutions', value: props.stats.institutions, href: route('admin.organizations.index'), action: 'View organizations' },
    { label: 'Total examinations', value: props.stats.examinations, href: route('admin.examinations.index'), action: 'Examination directory' },
    { label: 'Total courses', value: props.stats.courses, note: 'Not yet available — courses arrive in the LMS phase.' },
    { label: 'Total tests', value: props.stats.tests, note: 'Not yet available — tests arrive in the examination phase.' },
    {
        label: 'Revenue',
        value: props.stats.revenue === null || props.stats.revenue === undefined
            ? null : `NPR ${Number(props.stats.revenue).toFixed(2)}`,
        note: 'Not yet available — payments arrive in the Finance phase.',
    },
    {
        label: 'Pending approvals',
        value: pending.value.total,
        note: [
            pending.value.teacher !== null && pending.value.teacher !== undefined ? `${pending.value.teacher} teacher` : null,
            pending.value.institution !== null && pending.value.institution !== undefined ? `${pending.value.institution} institution` : null,
        ].filter(Boolean).join(' · ') || null,
        href: pending.value.teacher !== null && pending.value.teacher !== undefined
            ? route('admin.teacher-applications.index', { status: 'pending' })
            : route('admin.institution-applications.index', { status: 'pending' }),
        action: 'Review queue',
    },
].filter((card) => card.value !== null && card.value !== undefined));

function formatTime(iso) {
    if (!iso) return '';
    return new Date(iso).toLocaleString('en-GB', { dateStyle: 'medium', timeStyle: 'short' });
}
</script>

<template>
    <Head title="Admin dashboard" />

    <AdminLayout>
        <PageHeader
            :title="`Welcome, ${user?.name ?? 'Admin'}`"
            :subtitle="`Central platform administration · ${(user?.roles ?? []).join(', ')}`"
        />

        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard
                v-for="card in cards" :key="card.label"
                :label="card.label" :value="card.value" :note="card.note"
                :href="card.href" :action="card.action"
            />
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <AppCard v-if="breakdowns.examinations_by_category">
                <BarBreakdown
                    title="Examinations by category"
                    :items="breakdowns.examinations_by_category"
                    empty-text="No examination categories yet."
                />
                <AppButton variant="ghost" size="sm" :href="route('admin.categories.index')" class="mt-4 -ml-3">
                    Manage categories →
                </AppButton>
            </AppCard>
            <AppCard v-if="breakdowns.users_by_group">
                <BarBreakdown title="Users by group" :items="breakdowns.users_by_group" />
                <p v-if="stats.suspended_users !== null && stats.suspended_users !== undefined" class="mt-4 text-sm">
                    Suspended users: <strong class="text-heading">{{ stats.suspended_users }}</strong>
                    <Link :href="route('admin.users.index', { status: 'suspended' })" class="ml-2 font-semibold text-primary hover:text-primary-dark">
                        Review
                    </Link>
                </p>
            </AppCard>
        </div>

        <AppCard v-if="recent_activity" class="mt-6">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h3>Recent activity</h3>
                <AppButton variant="ghost" size="sm" :href="route('admin.audit.index')">All audit logs →</AppButton>
            </div>
            <AppEmptyState
                v-if="recent_activity.length === 0"
                title="No activity yet"
                description="Sensitive actions (role changes, approvals, directory edits) will appear here."
            />
            <ul v-else class="divide-y divide-line">
                <li v-for="entry in recent_activity" :key="entry.id" class="flex flex-wrap items-center justify-between gap-2 py-3">
                    <span class="text-sm">
                        <strong class="font-semibold text-heading">{{ entry.actor ?? 'System' }}</strong>
                        <span class="ml-2 font-mono text-[13px]">{{ entry.action }}</span>
                    </span>
                    <span class="text-[13px]">{{ formatTime(entry.created_at) }}</span>
                </li>
            </ul>
        </AppCard>
    </AdminLayout>
</template>
