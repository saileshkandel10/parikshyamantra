<script setup>
import { inject } from 'vue';
import DashboardShell from '@/Layouts/DashboardShell.vue';

const route = inject('route');

const navItems = [
    { label: 'Dashboard', href: route('institution.dashboard'), active: route().current('institution.dashboard') || route().current('institution.organizations.*') },
    { label: 'Register institution', href: route('applications.institution.show'), active: route().current('applications.institution.*') },
    { label: 'Become a teacher', href: route('applications.teacher.show'), active: route().current('applications.teacher.*') },
    { label: 'My profile', href: route('profile.show'), active: route().current('profile.*') },
];
</script>

<template>
    <DashboardShell area-label="Institution" :nav-items="navItems">
        <slot />
    </DashboardShell>
</template>
