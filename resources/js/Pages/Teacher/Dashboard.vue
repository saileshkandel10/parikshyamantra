<script setup>
import { inject } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import StatCard from '@/Components/StatCard.vue';
defineProps({ teacherProfile: { type: Object, default: null }, organizations: Array,
    stats: Object, upcomingLive: Array, myCourses: Array });
const route = inject('route');
const fmt = (n) => n === null || n === undefined ? '—'
    : 'NPR ' + Number(n).toLocaleString('en-IN', { minimumFractionDigits: 2 });
</script>
<template>
    <Head title="Teacher dashboard" />
    <TeacherLayout>
        <PageHeader icon="graduation-cap" title="Teacher dashboard" subtitle="Your courses, students, grading queue and earnings.">
            <template #actions>
                <AppButton :href="route('teacher.courses.create')">New course</AppButton>
                <AppButton variant="outline" :href="route('teacher.profile.show')">My profile</AppButton>
            </template>
        </PageHeader>
        <div class="mb-5 flex flex-wrap gap-2">
            <AppBadge v-if="teacherProfile" class="capitalize">
                {{ (teacherProfile.teacher_type ?? 'teacher').replaceAll('_',' ') }}</AppBadge>
            <AppBadge v-if="teacherProfile" :variant="teacherProfile.is_verified ? 'success' : 'neutral'" class="capitalize">
                {{ teacherProfile.verification_status ?? 'pending' }}</AppBadge>
            <AppBadge v-for="org in organizations" :key="org.id" variant="neutral">{{ org.name }}</AppBadge>
        </div>
        <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <StatCard label="My courses" :value="stats.courses" :note="`${stats.published_courses} published`"
                :href="route('teacher.courses.index')" action="Manage courses" />
            <StatCard label="Students" :value="stats.students" note="Across your courses" />
            <StatCard label="Pending grading" :value="stats.pending_grading"
                :href="route('teacher.assignments.index')" action="Grade now" />
            <StatCard label="Course invitations" :value="stats.pending_invitations"
                :href="route('teacher.invitations.index')" action="Review invitations" />
            <StatCard label="Earnings available" :value="fmt(stats.earnings_available)"
                :note="stats.earnings_pending !== null ? `${fmt(stats.earnings_pending)} pending` : null"
                :href="route('teacher.earnings.index')" action="View earnings" />
            <StatCard label="Upcoming live classes" :value="upcomingLive.length"
                :href="route('teacher.live-classes.index')" action="Schedule" />
        </div>
        <div class="grid gap-5 lg:grid-cols-2">
            <section>
                <h2 class="mb-3 text-xl">Recent courses</h2>
                <AppEmptyState v-if="!myCourses.length" title="No courses yet"
                    description="Create your first course, build its curriculum, then submit it for review." />
                <AppCard v-else class="!p-0 overflow-hidden">
                    <ul class="divide-y divide-line">
                        <li v-for="c in myCourses" :key="c.id">
                            <Link :href="route('teacher.courses.show', c.id)"
                                class="flex min-h-[56px] flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-surface">
                                <span class="min-w-0">
                                    <span class="block truncate font-medium text-heading">{{ c.title_en }}</span>
                                    <span class="block text-[13px]">{{ c.lessons_count }} lesson(s) · {{ c.enrollments_count }} enrollment(s)</span>
                                </span>
                                <AppBadge class="capitalize">{{ c.status.replaceAll('_',' ') }}</AppBadge>
                            </Link>
                        </li>
                    </ul>
                </AppCard>
            </section>
            <section>
                <h2 class="mb-3 text-xl">Upcoming live classes</h2>
                <AppEmptyState v-if="!upcomingLive.length" title="Nothing scheduled" />
                <AppCard v-else class="!p-0 overflow-hidden">
                    <ul class="divide-y divide-line">
                        <li v-for="lc in upcomingLive" :key="lc.id" class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                            <span class="min-w-0">
                                <span class="block truncate font-medium text-heading">{{ lc.title_en }}</span>
                                <span class="block text-[13px]">{{ lc.course?.title_en }} · {{ new Date(lc.starts_at).toLocaleString() }}</span>
                            </span>
                            <AppBadge class="capitalize">{{ lc.status }}</AppBadge>
                        </li>
                    </ul>
                </AppCard>
            </section>
        </div>
    </TeacherLayout>
</template>
