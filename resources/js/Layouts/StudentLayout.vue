<script setup>
import { computed, inject } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import DashboardShell from '@/Layouts/DashboardShell.vue';

const route = inject('route');
const page = usePage();
const unread = computed(() => page.props.auth?.user?.unread_notifications ?? 0);
const cur = (p) => route().current(p);

const navItems = computed(() => [
    { label: 'Dashboard', href: route('student.dashboard'), active: cur('student.dashboard') },
    { heading: true, label: 'Learn' },
    { label: 'My examinations', href: route('student.my-examinations'), active: cur('student.my-examinations') },
    { label: 'Exam directory', href: route('student.directory'), active: cur('student.directory') },
    { label: 'My courses', href: route('student.courses.index'), active: cur('student.courses.*') || cur('student.lessons.*') },
    { label: 'Study materials', href: route('student.materials.index'), active: cur('student.materials.*') },
    { heading: true, label: 'Exams' },
    { label: 'Practice tests', href: route('student.practice-tests'), active: cur('student.practice-tests') },
    { label: 'Mock tests', href: route('student.mock-tests'), active: cur('student.mock-tests') },
    { label: 'All tests', href: route('student.tests.index'), active: cur('student.tests.*') || cur('student.attempts.*') },
    { label: 'Results', href: route('student.results'), active: cur('student.results') },
    { heading: true, label: 'Progress' },
    { label: 'Performance analytics', href: route('student.analytics'), active: cur('student.analytics') },
    { label: 'Weak-topic analysis', href: route('student.weak-topics'), active: cur('student.weak-topics') },
    { label: 'Study assistant (AI)', href: route('student.assistant'), active: cur('student.assistant*') },
    { label: 'Study planner', href: route('student.planner'), active: cur('student.planner*') },
    { label: 'Notes summarizer', href: route('student.summaries'), active: cur('student.summaries*') },
    { label: 'Learning history', href: route('student.history'), active: cur('student.history') },
    { label: 'Bookmarks', href: route('student.bookmarks.index'), active: cur('student.bookmarks.*') },
    { label: 'Certificates', href: route('student.certificates'), active: cur('student.certificates') },
    { heading: true, label: 'My institutions' },
    { label: 'My institutions', href: route('student.institutions.index'), active: cur('student.institutions.index') },
    { label: 'Institution schedules', href: route('student.institutions.schedules'), active: cur('student.institutions.schedules') },
    { label: 'My attendance', href: route('student.institutions.attendance'), active: cur('student.institutions.attendance') },
    { heading: true, label: 'Account' },
    { label: `Notifications${unread.value ? ` (${unread.value})` : ''}`, href: route('student.notifications'), active: cur('student.notifications*') },
    { label: 'Packages', href: route('packages.index'), active: cur('packages.*') },
    { label: 'Cart', href: route('student.cart'), active: cur('student.cart') },
    { label: 'Subscriptions', href: route('student.subscriptions'), active: cur('student.subscriptions') },
    { label: 'Orders & payments', href: route('student.orders'), active: cur('student.orders') || cur('student.orders.show') },
    { label: 'My profile', href: route('profile.show'), active: cur('profile.*') },
    { label: 'Become a teacher', href: route('applications.teacher.show'), active: cur('applications.teacher.*') },
    { label: 'Register institution', href: route('applications.institution.show'), active: cur('applications.institution.*') },
]);

const bottomNav = computed(() => [
    { label: 'Home', href: route('student.dashboard'), active: cur('student.dashboard') },
    { label: 'Courses', href: route('student.courses.index'), active: cur('student.courses.*') || cur('student.lessons.*') },
    { label: 'Tests', href: route('student.mock-tests'), active: cur('student.mock-tests') || cur('student.practice-tests') || cur('student.tests.*') },
    { label: 'Results', href: route('student.results'), active: cur('student.results') },
    { label: 'Alerts', href: route('student.notifications'), active: cur('student.notifications*'), badge: unread.value },
]);
</script>

<template>
    <DashboardShell area-label="Student" :nav-items="navItems">
        <div class="pb-20 lg:pb-0">
            <slot />
        </div>
        <nav aria-label="Student quick navigation"
            class="fixed inset-x-0 bottom-0 z-40 grid grid-cols-5 border-t border-line bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden">
            <Link v-for="item in bottomNav" :key="item.label" :href="item.href"
                class="relative flex min-h-[56px] flex-col items-center justify-center gap-0.5 px-1 text-[12px] font-semibold"
                :class="item.active ? 'text-primary' : 'text-body'"
                :aria-current="item.active ? 'page' : undefined">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true">
                    <rect x="3" y="3" width="7" height="7" rx="1.5" /><rect x="14" y="3" width="7" height="7" rx="1.5" />
                    <rect x="3" y="14" width="7" height="7" rx="1.5" /><rect x="14" y="14" width="7" height="7" rx="1.5" />
                </svg>
                {{ item.label }}
                <span v-if="item.badge" class="absolute right-[calc(50%-18px)] top-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-accent px-1 text-[11px] font-bold text-white">
                    {{ item.badge }}
                </span>
            </Link>
        </nav>
    </DashboardShell>
</template>
