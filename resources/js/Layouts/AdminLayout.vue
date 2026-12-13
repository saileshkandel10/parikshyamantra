<script setup>
import { computed, inject } from 'vue';
import { usePage } from '@inertiajs/vue3';
import DashboardShell from '@/Layouts/DashboardShell.vue';

const route = inject('route');
const page = usePage();

const permissions = computed(() => page.props.auth?.user?.permissions ?? []);
const can = (permission) => permissions.value.includes(permission);

// Sidebar sections are permission-gated and only link to real routes.
const navItems = computed(() => {
    const items = [
        { label: 'Dashboard', href: route('admin.dashboard'), active: route().current('admin.dashboard') },
    ];

    if (can('users.view')) {
        items.push({ label: 'Users', href: route('admin.users.index'), active: route().current('admin.users.*') });
    }
    if (can('teacher-applications.review')) {
        items.push({ label: 'Teacher applications', href: route('admin.teacher-applications.index'), active: route().current('admin.teacher-applications.*') });
    }
    if (can('institution-applications.review')) {
        items.push({ label: 'Institution applications', href: route('admin.institution-applications.index'), active: route().current('admin.institution-applications.*') });
    }
    if (can('organizations.view')) {
        items.push({ label: 'Organizations', href: route('admin.organizations.index'), active: route().current('admin.organizations.*') });
    }
    if (can('directory.view')) {
        items.push({ heading: true, label: 'Examination Directory' });
        const directoryItems = [
            ['Categories', 'admin.categories.index', 'admin.categories.*'],
            ['Exam Organizations', 'admin.exam-organizations.index', 'admin.exam-organizations.*'],
            ['Examinations', 'admin.examinations.index', 'admin.examinations.*'],
            ['Levels & Positions', 'admin.exam-levels.index', 'admin.exam-levels.*'],
            ['Syllabus Versions', 'admin.syllabus-versions.index', 'admin.syllabus-versions.*'],
            ['Subjects', 'admin.subjects.index', 'admin.subjects.*'],
            ['Topics', 'admin.topics.index', 'admin.topics.*'],
            ['Subtopics', 'admin.subtopics.index', 'admin.subtopics.*'],
            ['Syllabus Items', 'admin.syllabus-items.index', 'admin.syllabus-items.*'],
            ['References', 'admin.references.index', 'admin.references.*'],
        ];
        for (const [label, name, pattern] of directoryItems) {
            items.push({ label, href: route(name), active: route().current(pattern) });
        }
        items.push({ heading: true, label: 'Administration' });
    }
    if (can('roles.view')) {
        items.push({ label: 'Roles', href: route('admin.roles.index'), active: route().current('admin.roles.*') });
    }
    if (can('permissions.view')) {
        items.push({ label: 'Permissions', href: route('admin.permissions.index'), active: route().current('admin.permissions.*') });
    }
    if (can('audit.view')) {
        items.push({ label: 'Audit logs', href: route('admin.audit.index'), active: route().current('admin.audit.*') });
    }

    items.push({ label: 'My profile', href: route('profile.show'), active: route().current('profile.*') });

    return items;
});
</script>

<template>
    <DashboardShell area-label="Admin" :nav-items="navItems">
        <slot />
    </DashboardShell>
</template>
