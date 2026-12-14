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
