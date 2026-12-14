<script setup>
import { computed, inject } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import DashboardShell from '@/Layouts/DashboardShell.vue';

const route = inject('route');
const page = usePage();

const institution = computed(() => page.props.institution ?? { organizations: [], current: null });
const current = computed(() => institution.value.current);
const organizations = computed(() => institution.value.organizations ?? []);
const permissions = computed(() => current.value?.permissions ?? []);
const can = (key) => permissions.value.includes(key);

function switchOrganization(event) {
    const slug = event.target.value;
    if (slug) router.visit(route('institution.org.dashboard', slug));
}

const navItems = computed(() => {
    const items = [];
    const org = current.value;
    if (org) {
        const s = org.slug;
        const cur = (name) => route().current(`institution.org.${name}`);
        items.push({ label: 'Dashboard', icon: 'dashboard', href: route('institution.org.dashboard', s), active: cur('dashboard') });
        if (can('profile.view')) items.push({ label: 'Profile', icon: 'user', href: route('institution.org.profile', s), active: cur('profile') });
        if (can('members.view')) items.push({ label: 'Members & roles', icon: 'shield', href: route('institution.org.members', s), active: cur('members') });
        if (can('students.view')) items.push({ label: 'Students', icon: 'users', href: route('institution.org.students', s), active: route().current('institution.org.students*') });
        if (can('groups.view')) items.push({ label: 'Groups / batches', icon: 'users', href: route('institution.org.groups', s), active: route().current('institution.org.groups*') });
        if (can('teachers.view')) items.push({ label: 'Teachers', icon: 'graduation-cap', href: route('institution.org.teachers', s), active: cur('teachers') });
        if (can('courses.view')) items.push({ label: 'Courses', icon: 'play-circle', href: route('institution.org.courses', s), active: cur('courses') });
        if (can('tests.view')) items.push({ label: 'Tests', icon: 'clipboard-check', href: route('institution.org.tests', s), active: cur('tests') });
        if (can('schedules.view')) items.push({ label: 'Schedules', icon: 'calendar', href: route('institution.org.schedules', s), active: cur('schedules') });
        if (can('attendance.view')) items.push({ label: 'Attendance', icon: 'user-check', href: route('institution.org.attendance', s), active: cur('attendance') });
        if (can('analytics.view')) items.push({ label: 'Analytics', icon: 'chart-line', href: route('institution.org.analytics', s), active: cur('analytics') });
        if (can('reports.view')) items.push({ label: 'Reports', icon: 'chart-bar', href: route('institution.org.reports', s), active: cur('reports') });
        if (can('subscription.view')) items.push({ label: 'Subscription', icon: 'refresh', href: route('institution.org.subscription', s), active: cur('subscription') });
        if (can('invoices.view')) items.push({ label: 'Invoices', icon: 'receipt', href: route('institution.org.invoices', s), active: route().current('institution.org.invoices*') });
    } else {
        items.push(
            { label: 'Dashboard', icon: 'dashboard', href: route('institution.dashboard'), active: route().current('institution.dashboard') || route().current('institution.organizations.*') },
        );
        // Direct links to each institution the user belongs to.
        organizations.value.forEach((org) => {
            items.push({ label: org.name, href: route('institution.org.dashboard', org.slug), active: false });
        });
    }
    items.push(
        { label: 'Register institution', icon: 'building', href: route('applications.institution.show'), active: route().current('applications.institution.*') },
        { label: 'Become a teacher', icon: 'graduation-cap', href: route('applications.teacher.show'), active: route().current('applications.teacher.*') },
        { label: 'My profile', icon: 'user', href: route('profile.show'), active: route().current('profile.*') },
    );
    return items;
});
</script>

<template>
    <DashboardShell area-label="Institution" :nav-items="navItems">
        <div v-if="organizations.length > 1" class="mb-4 flex flex-wrap items-center gap-3 rounded-2xl border border-line bg-white p-3">
            <label for="org-switcher" class="text-sm font-semibold text-heading">Institution</label>
            <select
                id="org-switcher"
                class="min-h-[44px] flex-1 rounded-xl border border-line bg-surface px-3 text-sm font-medium text-heading sm:max-w-sm"
                :value="current?.slug ?? ''"
                @change="switchOrganization"
            >
                <option value="" disabled>Select institution</option>
                <option v-for="org in organizations" :key="org.id" :value="org.slug">
                    {{ org.name }} ({{ org.membership_role }})
                </option>
            </select>
            <span v-if="current" class="text-sm text-body">Signed in as {{ current.membership_role }}</span>
        </div>
        <slot />
    </DashboardShell>
</template>
