<script setup>
import { inject } from 'vue';
import DashboardShell from '@/Layouts/DashboardShell.vue';

const route = inject('route');

const navItems = [
    { label: 'Dashboard', href: route('teacher.dashboard'), active: route().current('teacher.dashboard') },
    { heading: true, label: 'Question Bank' },
    { label: 'My questions', href: route('teacher.questions.index'), active: route().current('teacher.questions.index') || route().current('teacher.questions.show') || route().current('teacher.questions.edit') },
    { label: 'New question', href: route('teacher.questions.create'), active: route().current('teacher.questions.create') },
    { label: 'Passages', href: route('teacher.passages.index'), active: route().current('teacher.passages.*') },
    { label: 'Import questions', href: route('teacher.questions.import'), active: route().current('teacher.questions.import') },
    { heading: true, label: 'Examination Engine' },
    { label: 'My tests', href: route('teacher.tests.index'), active: route().current('teacher.tests.*') },
    { label: 'New test', href: route('teacher.tests.create'), active: false },
    { heading: true, label: 'Learning' },
    { label: 'My courses', href: route('teacher.courses.index'), active: route().current('teacher.courses.*') },
    { label: 'New course', href: route('teacher.courses.create'), active: false },
    { label: 'Study materials', href: route('teacher.materials.index'), active: route().current('teacher.materials.*') },
    { label: 'Assignments', href: route('teacher.assignments.index'), active: route().current('teacher.assignments.*') },
    { label: 'Live classes', href: route('teacher.live-classes.index'), active: route().current('teacher.live-classes.*') },
    { label: 'Course invitations', href: route('teacher.invitations.index'), active: route().current('teacher.invitations.*') },
    { heading: true, label: 'Analytics & AI' },
    { label: 'Teacher analytics', href: route('teacher.analytics'), active: route().current('teacher.analytics') },
    { label: 'AI draft questions', href: route('teacher.ai-questions.index'), active: route().current('teacher.ai-questions.*') },
    { label: 'Notes summarizer', href: route('teacher.summaries'), active: route().current('teacher.summaries*') },
    { heading: true, label: 'Marketplace' },
    { label: 'My packages', href: route('teacher.packages.index'), active: route().current('teacher.packages.*') },
    { label: 'Earnings', href: route('teacher.earnings.index'), active: route().current('teacher.earnings.*') },
    { label: 'Payouts', href: route('teacher.payouts.index'), active: route().current('teacher.payouts.*') },
    { label: 'Teacher profile', href: route('teacher.profile.show'), active: route().current('teacher.profile.*') },
    { heading: true, label: 'Account' },
    { label: 'Teacher application', href: route('applications.teacher.show'), active: route().current('applications.teacher.*') },
    { label: 'Register institution', href: route('applications.institution.show'), active: route().current('applications.institution.*') },
    { label: 'My profile', href: route('profile.show'), active: route().current('profile.*') },
];
</script>

<template>
    <DashboardShell area-label="Teacher" :nav-items="navItems">
        <slot />
    </DashboardShell>
</template>
