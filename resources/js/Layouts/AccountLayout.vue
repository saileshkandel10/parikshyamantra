<script setup>
import { computed, inject } from 'vue';
import { usePage } from '@inertiajs/vue3';
import DashboardShell from '@/Layouts/DashboardShell.vue';

const route = inject('route');
const page = usePage();

const navItems = computed(() => {
    const items = (page.props.auth?.user?.portals ?? []).map((portal) => ({
        label: `${portal.label} dashboard`,
        href: portal.href,
        active: false,
    }));

    items.push(
        { label: 'My profile', href: route('profile.show'), active: route().current('profile.*') },
        { label: 'Become a teacher', href: route('applications.teacher.show'), active: route().current('applications.teacher.*') },
        { label: 'Register institution', href: route('applications.institution.show'), active: route().current('applications.institution.*') },
    );

    return items;
});
</script>

<template>
    <DashboardShell area-label="My account" :nav-items="navItems">
        <slot />
    </DashboardShell>
</template>
