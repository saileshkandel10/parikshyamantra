<script setup>
import { computed, inject } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import DashboardShell from '@/Layouts/DashboardShell.vue';
import AppIcon from '@/Components/AppIcon.vue';

const route = inject('route');
const page = usePage();
const unread = computed(() => page.props.auth?.user?.unread_notifications ?? 0);
const cur = (p) => route().current(p);

const navItems = computed(() => [
    { label: 'Dashboard', icon: 'dashboard', href: route('student.dashboard'), active: cur('student.dashboard') },
    { heading: true, label: 'Learn' },
    { label: 'My examinations', icon: 'clipboard-list', href: route('student.my-examinations'), active: cur('student.my-examinations') },
    { label: 'Exam directory', icon: 'compass', href: route('student.directory'), active: cur('student.directory') },
    { label: 'My courses', icon: 'play-circle', href: route('student.courses.index'), active: cur('student.courses.*') || cur('student.lessons.*') },
    { label: 'Study materials', icon: 'folder', href: route('student.materials.index'), active: cur('student.materials.*') },
    { heading: true, label: 'Exams' },
    { label: 'Practice tests', icon: 'clipboard-check', href: route('student.practice-tests'), active: cur('student.practice-tests') },
    { label: 'Mock tests', icon: 'timer', href: route('student.mock-tests'), active: cur('student.mock-tests') },
    { label: 'All tests', icon: 'layers', href: route('student.tests.index'), active: cur('student.tests.*') || cur('student.attempts.*') },
    { label: 'Results', icon: 'trophy', href: route('student.results'), active: cur('student.results') },
    { heading: true, label: 'Progress' },
    { label: 'Performance analytics', icon: 'chart-line', href: route('student.analytics'), active: cur('student.analytics') },
    { label: 'Weak-topic analysis', icon: 'target', href: route('student.weak-topics'), active: cur('student.weak-topics') },
    { label: 'Study assistant (AI)', icon: 'sparkles', href: route('student.assistant'), active: cur('student.assistant*') },
    { label: 'Study planner', icon: 'calendar-check', href: route('student.planner'), active: cur('student.planner*') },
    { label: 'Notes summarizer', icon: 'file-text', href: route('student.summaries'), active: cur('student.summaries*') },
    { label: 'Learning history', icon: 'history', href: route('student.history'), active: cur('student.history') },
    { label: 'Bookmarks', icon: 'bookmark', href: route('student.bookmarks.index'), active: cur('student.bookmarks.*') },
    { label: 'Certificates', icon: 'award', href: route('student.certificates'), active: cur('student.certificates') },
    { heading: true, label: 'My institutions' },
    { label: 'My institutions', icon: 'building', href: route('student.institutions.index'), active: cur('student.institutions.index') },
    { label: 'Institution schedules', icon: 'calendar', href: route('student.institutions.schedules'), active: cur('student.institutions.schedules') },
    { label: 'My attendance', icon: 'user-check', href: route('student.institutions.attendance'), active: cur('student.institutions.attendance') },
    { heading: true, label: 'Account' },
    { icon: 'bell', label: `Notifications${unread.value ? ` (${unread.value})` : ''}`, href: route('student.notifications'), active: cur('student.notifications*') },
    { label: 'Packages', icon: 'package', href: route('packages.index'), active: cur('packages.*') },
    { label: 'Cart', icon: 'shopping-cart', href: route('student.cart'), active: cur('student.cart') },
    { label: 'Subscriptions', icon: 'refresh', href: route('student.subscriptions'), active: cur('student.subscriptions') },
    { label: 'Orders & payments', icon: 'receipt', href: route('student.orders'), active: cur('student.orders') || cur('student.orders.show') },
    { label: 'My profile', icon: 'user', href: route('profile.show'), active: cur('profile.*') },
    { label: 'Become a teacher', icon: 'graduation-cap', href: route('applications.teacher.show'), active: cur('applications.teacher.*') },
    { label: 'Register institution', icon: 'building', href: route('applications.institution.show'), active: cur('applications.institution.*') },
]);

const bottomNav = computed(() => [
    { label: 'Home', icon: 'home', href: route('student.dashboard'), active: cur('student.dashboard') },
    { label: 'Courses', icon: 'play-circle', href: route('student.courses.index'), active: cur('student.courses.*') || cur('student.lessons.*') },
    { label: 'Tests', icon: 'clipboard-check', href: route('student.mock-tests'), active: cur('student.mock-tests') || cur('student.practice-tests') || cur('student.tests.*') },
    { label: 'Results', icon: 'trophy', href: route('student.results'), active: cur('student.results') },
    { label: 'Alerts', icon: 'bell', href: route('student.notifications'), active: cur('student.notifications*'), badge: unread.value },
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
                <AppIcon :name="item.icon" class="h-[22px] w-[22px] transition-transform duration-200" :class="item.active ? 'scale-110' : ''" />
                {{ item.label }}
                <span v-if="item.badge" class="absolute right-[calc(50%-18px)] top-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-accent px-1 text-[11px] font-bold text-white">
                    {{ item.badge }}
                </span>
            </Link>
        </nav>
    </DashboardShell>
</template>
