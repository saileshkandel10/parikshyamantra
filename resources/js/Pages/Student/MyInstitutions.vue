<script setup>
import { inject } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';

defineProps({ institutions: { type: Array, default: () => [] } });
const route = inject('route');
const fmtDate = (v) => (v ? new Date(v).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '—');
</script>

<template>
    <Head title="My institutions" />
    <StudentLayout>
        <PageHeader title="My institutions" subtitle="Every institution your one account belongs to — groups, schedules and attendance in one place.">
            <template #actions>
                <AppButton variant="outline" :href="route('student.institutions.schedules')">Schedules</AppButton>
                <AppButton variant="outline" :href="route('student.institutions.attendance')">Attendance</AppButton>
            </template>
        </PageHeader>

        <div v-if="institutions.length" class="grid gap-4 md:grid-cols-2">
            <AppCard v-for="org in institutions" :key="org.id">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3>{{ org.name }}</h3>
                        <p class="text-sm text-body">
                            <span v-if="org.district">{{ org.district }}<span v-if="org.province">, {{ org.province }}</span> · </span>
                            <span class="capitalize">{{ org.membership_role }}</span>
                        </p>
                    </div>
                    <AppBadge v-if="org.attendance_percent !== null" variant="neutral">
                        {{ org.attendance_percent }}% attendance
                    </AppBadge>
                </div>
                <div class="mt-3 flex flex-wrap gap-1">
                    <AppBadge v-for="g in org.groups" :key="g.id">{{ g.name_en }} ({{ g.code }})</AppBadge>
                    <span v-if="!org.groups.length" class="text-sm text-body">Not in a group yet.</span>
                </div>
                <div v-if="org.upcoming_schedules.length" class="mt-4">
                    <p class="text-sm font-semibold text-heading">Upcoming</p>
                    <ul class="mt-1 space-y-1 text-sm text-body">
                        <li v-for="s in org.upcoming_schedules" :key="s.id">
                            {{ s.title }} — {{ fmtDate(s.starts_at) }}<span v-if="s.venue"> · {{ s.venue }}</span>
                        </li>
                    </ul>
                </div>
                <Link :href="route('public.institutions.show', org.slug)" class="mt-4 inline-block text-sm font-semibold text-primary">
                    Public profile
                </Link>
            </AppCard>
        </div>
        <AppEmptyState v-else title="No institutions yet"
            description="When an institution adds or invites you, it will appear here. You can also register your own institution.">
            <template #action>
                <AppButton :href="route('applications.institution.show')">Register institution</AppButton>
            </template>
        </AppEmptyState>
    </StudentLayout>
</template>
