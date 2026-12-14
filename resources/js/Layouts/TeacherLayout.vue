<script setup>
import { inject } from 'vue';
import DashboardShell from '@/Layouts/DashboardShell.vue';

const route = inject('route');

const navItems = [
    { label: 'Dashboard', icon: 'dashboard', href: route('teacher.dashboard'), active: route().current('teacher.dashboard') },
    { heading: true, label: 'Question Bank' },
    { label: 'My questions', icon: 'help-circle', href: route('teacher.questions.index'), active: route().current('teacher.questions.index') || route().current('teacher.questions.show') || route().current('teacher.questions.edit') },
    { label: 'New question', icon: 'plus', href: route('teacher.questions.create'), active: route().current('teacher.questions.create') },
    { label: 'Passages', icon: 'book-open', href: route('teacher.passages.index'), active: route().current('teacher.passages.*') },
    { label: 'Import questions', icon: 'upload', href: route('teacher.questions.import'), active: route().current('teacher.questions.import') },
    { heading: true, label: 'Examination Engine' },
    { label: 'My tests', icon: 'clipboard-check', href: route('teacher.tests.index'), active: route().current('teacher.tests.*') },
    { label: 'New test', icon: 'plus', href: route('teacher.tests.create'), active: false },
    { heading: true, label: 'Learning' },
    { label: 'My courses', icon: 'play-circle', href: route('teacher.courses.index'), active: route().current('teacher.courses.*') },
    { label: 'New course', icon: 'plus', href: route('teacher.courses.create'), active: false },
    { label: 'Study materials', icon: 'folder', href: route('teacher.materials.index'), active: route().current('teacher.materials.*') },
    { label: 'Assignments', icon: 'file-text', href: route('teacher.assignments.index'), active: route().current('teacher.assignments.*') },
    { label: 'Live classes', icon: 'radio', href: route('teacher.live-classes.index'), active: route().current('teacher.live-classes.*') },
    { label: 'Course invitations', icon: 'mail', href: route('teacher.invitations.index'), active: route().current('teacher.invitations.*') },
    { heading: true, label: 'Analytics & AI' },
    { label: 'Teacher analytics', icon: 'chart-line', href: route('teacher.analytics'), active: route().current('teacher.analytics') },
    { label: 'AI draft questions', icon: 'sparkles', href: route('teacher.ai-questions.index'), active: route().current('teacher.ai-questions.*') },
    { label: 'Notes summarizer', icon: 'file-text', href: route('teacher.summaries'), active: route().current('teacher.summaries*') },
    { heading: true, label: 'Marketplace' },
    { label: 'My packages', icon: 'package', href: route('teacher.packages.index'), active: route().current('teacher.packages.*') },
    { label: 'Earnings', icon: 'wallet', href: route('teacher.earnings.index'), active: route().current('teacher.earnings.*') },
    { label: 'Payouts', icon: 'wallet', href: route('teacher.payouts.index'), active: route().current('teacher.payouts.*') },
    { label: 'Teacher profile', icon: 'graduation-cap', href: route('teacher.profile.show'), active: route().current('teacher.profile.*') },
    { heading: true, label: 'Account' },
    { label: 'Teacher application', icon: 'graduation-cap', href: route('applications.teacher.show'), active: route().current('applications.teacher.*') },
    { label: 'Register institution', icon: 'building', href: route('applications.institution.show'), active: route().current('applications.institution.*') },
    { label: 'My profile', icon: 'user', href: route('profile.show'), active: route().current('profile.*') },
];
</script>

<template>
    <DashboardShell area-label="Teacher" :nav-items="navItems">
        <slot />
    </DashboardShell>
</template>
