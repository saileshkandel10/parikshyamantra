<script setup>
import { computed, inject } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppAlert from '@/Components/AppAlert.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppBadge from '@/Components/AppBadge.vue';
import StatCard from '@/Components/StatCard.vue';
import TestCard from '@/Components/Student/TestCard.vue';
import CourseCard from '@/Components/Student/CourseCard.vue';
import MaterialCard from '@/Components/Student/MaterialCard.vue';

const props = defineProps({
    summary: Object, goals: Array, enrolledCourses: Array, upcomingExams: Array,
    recentActivities: Array, recommended: Object, weakTopics: Array,
    notifications: Array, unreadNotifications: Number, organizations: Array,
    phoneVerified: Boolean, hasPhone: Boolean,
});
const route = inject('route');
const page = usePage();
const user = computed(() => page.props.auth?.user);
const activityLabel = (t) => t.replaceAll('_', ' ');
const fmt = (d) => d ? new Date(d).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '';
</script>
<template>
    <Head title="Student dashboard" />
    <StudentLayout>
        <PageHeader icon="graduation-cap" :title="`Welcome, ${user?.name ?? 'Student'}`"
            :subtitle="goals.length ? `Preparing for ${goals.map(g => g.label).join(', ')}` : 'Set your examination goals to get personalised recommendations.'" />

        <AppAlert v-if="hasPhone && !phoneVerified" variant="warning" title="Verify your mobile number" class="mb-6">
            Verified contact details help institutions and teachers reach you.
            <a :href="route('mobile.verification.show')" class="font-semibold text-primary">Verify now →</a>
        </AppAlert>
        <AppAlert v-if="!goals.length" variant="info" title="Set your examination goals" class="mb-6">
            Tell us which examinations you are preparing for and we will recommend relevant courses, tests and materials.
            <Link :href="route('student.my-examinations')" class="font-semibold text-primary">Set goals →</Link>
        </AppAlert>

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-3 xl:grid-cols-6">
            <StatCard label="Enrolled courses" :value="summary.enrolled_courses" :href="route('student.courses.index')" action="My courses" />
            <StatCard label="Upcoming exams" :value="summary.upcoming_exams" :href="route('student.mock-tests')" action="Mock tests" />
            <StatCard label="Tests attempted" :value="summary.tests_attempted" :href="route('student.results')" action="Results" />
            <StatCard label="Average score" :value="summary.average_score === null ? '—' : `${summary.average_score}%`" :href="route('student.analytics')" action="Analytics" />
            <StatCard label="Learning progress" :value="`${summary.learning_progress}%`"
                :note="`${summary.completed_lessons}/${summary.total_lessons} lessons completed`" />
            <StatCard label="Study streak" :value="`${summary.study_streak} day${summary.study_streak === 1 ? '' : 's'}`"
                :note="summary.study_streak > 0 ? 'Keep it going!' : 'Study today to start a streak'"
                :href="route('student.history')" action="History" />
        </div>

        <section class="mt-8">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 class="text-xl">Continue learning</h2>
                <Link :href="route('student.courses.index')" class="text-sm font-semibold text-primary">All courses →</Link>
            </div>
            <AppEmptyState v-if="!enrolledCourses.length" title="No enrolled courses yet"
                description="Browse free courses matched to your examination goals and enroll to start learning.">
                <template #action><AppButton :href="route('student.courses.index')">Browse courses</AppButton></template>
            </AppEmptyState>
            <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <CourseCard v-for="c in enrolledCourses" :key="c.id" :course="c" />
            </div>
        </section>

        <section class="mt-8">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 class="text-xl">Upcoming exams</h2>
                <Link :href="route('student.practice-tests')" class="text-sm font-semibold text-primary">Practice tests →</Link>
            </div>
            <AppEmptyState v-if="!upcomingExams.length" title="No upcoming exams"
                description="Published tests matching your goals will appear here when their window opens." />
            <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <TestCard v-for="t in upcomingExams" :key="t.id" :test="t" />
            </div>
        </section>

        <section v-if="recommended.courses.length || recommended.tests.length || recommended.materials.length" class="mt-8">
            <h2 class="mb-3 text-xl">Recommended for your goals</h2>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <CourseCard v-for="c in recommended.courses" :key="`c${c.id}`" :course="c" />
                <TestCard v-for="t in recommended.tests" :key="`t${t.id}`" :test="t" />
                <MaterialCard v-for="m in recommended.materials" :key="`m${m.id}`" :material="m" />
            </div>
        </section>

        <div class="mt-8 grid gap-5 lg:grid-cols-3">
            <AppCard>
                <h3>Weak topics</h3>
                <p v-if="!weakTopics.length" class="mt-2 text-sm">Attempt tests to discover topics that need more practice.</p>
                <ul v-else class="mt-3 space-y-3">
                    <li v-for="w in weakTopics" :key="w.topic_id">
                        <div class="flex justify-between gap-2 text-sm">
                            <span class="font-medium text-heading">{{ w.label }}</span>
                            <span>{{ w.accuracy }}% accuracy</span>
                        </div>
                        <div class="mt-1 h-2 overflow-hidden rounded-full bg-primary-light/50">
                            <div class="h-full bg-accent" :style="{ width: `${w.accuracy}%` }" />
                        </div>
                        <p class="mt-0.5 text-[12px]">{{ w.subject }} · {{ w.correct }}/{{ w.attempted }} correct</p>
                    </li>
                </ul>
                <AppButton variant="ghost" size="sm" class="mt-3 -ml-3" :href="route('student.weak-topics')">Weak-topic analysis →</AppButton>
            </AppCard>

            <AppCard>
                <h3>Recent activity</h3>
                <p v-if="!recentActivities.length" class="mt-2 text-sm">Your learning activity will appear here.</p>
                <ul v-else class="mt-3 space-y-2.5 text-sm">
                    <li v-for="a in recentActivities" :key="a.id" class="flex justify-between gap-3">
                        <span class="capitalize text-heading">{{ activityLabel(a.type) }}</span>
                        <span class="shrink-0 text-[12px]">{{ fmt(a.occurred_at) }}</span>
                    </li>
                </ul>
                <AppButton variant="ghost" size="sm" class="mt-3 -ml-3" :href="route('student.history')">Learning history →</AppButton>
            </AppCard>

            <AppCard>
                <div class="flex items-center justify-between gap-2">
                    <h3>Notifications</h3>
                    <AppBadge v-if="unreadNotifications" variant="accent">{{ unreadNotifications }} unread</AppBadge>
                </div>
                <p v-if="!notifications.length" class="mt-2 text-sm">No notifications yet.</p>
                <ul v-else class="mt-3 space-y-3 text-sm">
                    <li v-for="n in notifications" :key="n.id">
                        <p class="font-medium text-heading">{{ n.data?.title }}</p>
                        <p>{{ n.data?.message }}</p>
                        <p class="text-[12px]">{{ fmt(n.created_at) }}</p>
                    </li>
                </ul>
                <AppButton variant="ghost" size="sm" class="mt-3 -ml-3" :href="route('student.notifications')">All notifications →</AppButton>
            </AppCard>
        </div>

        <AppCard v-if="organizations.length" class="mt-6">
            <h3>Your organizations</h3>
            <ul class="mt-3 space-y-2.5">
                <li v-for="org in organizations" :key="org.id" class="flex items-center justify-between gap-3">
                    <span class="font-medium text-heading">{{ org.name }}</span>
                    <AppBadge class="capitalize">{{ org.membership_role }}</AppBadge>
                </li>
            </ul>
        </AppCard>
    </StudentLayout>
</template>
