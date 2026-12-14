<script setup>
import { inject } from 'vue';
import DashboardShell from '@/Layouts/DashboardShell.vue';

const route = inject('route');

const navItems = [
    { label: 'Dashboard', href: route('student.dashboard'), active: route().current('student.dashboard') },
    { label: 'Tests', href: route('student.tests.index'), active: route().current('student.tests.*') || route().current('student.attempts.*') },
    { label: 'Become a teacher', href: route('applications.teacher.show'), active: route().current('applications.teacher.*') },
    { label: 'Register institution', href: route('applications.institution.show'), active: route().current('applications.institution.*') },
    { label: 'My profile', href: route('profile.show'), active: route().current('profile.*') },
];
</script>

<template>
    <DashboardShell area-label="Student" :nav-items="navItems">
        <slot />
    </DashboardShell>
</template>
