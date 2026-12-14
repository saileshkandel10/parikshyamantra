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
    if (can('institutions.view')) {
        items.push({ heading: true, label: 'Institutions' });
        items.push({ label: 'Institutions & verification', href: route('admin.institutions.index'), active: route().current('admin.institutions.*') });
        if (can('subscriptions.manage')) items.push({ label: 'Subscription plans', href: route('admin.subscription-plans.index'), active: route().current('admin.subscription-plans.*') });
        if (can('invoices.manage')) items.push({ label: 'Institution invoices', href: route('admin.institution-invoices.index'), active: route().current('admin.institution-invoices.*') });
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
    if (can('questions.view') || can('questions.create') || can('questions.review')) {
        items.push({ heading: true, label: 'Question Bank' });
        items.push({ label: 'Questions', href: route('admin.questions.index'), active: route().current('admin.questions.index') || route().current('admin.questions.show') || route().current('admin.questions.create') || route().current('admin.questions.edit') });
        if (can('questions.create')) {
            items.push({ label: 'New question', href: route('admin.questions.create'), active: false });
            items.push({ label: 'Passages', href: route('admin.passages.index'), active: route().current('admin.passages.*') });
        }
        if (can('questions.review')) {
            items.push({ label: 'Review queue', href: route('admin.questions.review-queue'), active: route().current('admin.questions.review-queue') });
        }
        if (can('questions.import')) {
            items.push({ label: 'Import questions', href: route('admin.questions.import'), active: route().current('admin.questions.import') });
        }
        items.push({ heading: true, label: 'Administration' });
    }
    if (can('tests.view') || can('tests.create') || can('tests.review')) {
        items.push({ heading: true, label: 'Examination Engine' });
        items.push({ label: 'Tests', href: route('admin.tests.index'), active: route().current('admin.tests.*') });
        if (can('tests.create')) items.push({ label: 'New test', href: route('admin.tests.create'), active: false });
        if (can('tests.reevaluate.manage')) items.push({ label: 'Re-evaluations', href: route('admin.reevaluations.index'), active: route().current('admin.reevaluations.*') });
        items.push({ heading: true, label: 'Administration' });
    }
    if (can('courses.view') || can('courses.manage') || can('materials.view') || can('certificates.view') || can('orders.view') || can('finance.view')) {
        items.push({ heading: true, label: 'Learning' });
        if (can('courses.view') || can('courses.manage')) items.push({ label: 'Courses', href: route('admin.courses.index'), active: route().current('admin.courses.*') });
        if (can('materials.view') || can('materials.manage')) items.push({ label: 'Study materials', href: route('admin.materials.index'), active: route().current('admin.materials.*') });
        if (can('certificates.view') || can('certificates.manage')) items.push({ label: 'Certificates', href: route('admin.certificates.index'), active: route().current('admin.certificates.*') });
        if (can('orders.view') || can('finance.view')) items.push({ label: 'Orders', href: route('admin.orders.index'), active: route().current('admin.orders.*') });
        if (can('courses.review')) items.push({ label: 'Course reviews', href: route('admin.course-reviews.index'), active: route().current('admin.course-reviews.*') });
        if (can('courses.review')) items.push({ label: 'Teachers', href: route('admin.teachers.index'), active: route().current('admin.teachers.*') });
        if (can('assignments.manage')) items.push({ label: 'Assignments', href: route('admin.assignments.index'), active: route().current('admin.assignments.*') });
        if (can('live-classes.manage')) items.push({ label: 'Live classes', href: route('admin.live-classes.index'), active: route().current('admin.live-classes.*') });
        if (can('finance.view') || can('commission.manage')) items.push({ label: 'Commission rules', href: route('admin.commission-rules.index'), active: route().current('admin.commission-rules.*') });
        if (can('finance.view')) items.push({ label: 'Finance', href: route('admin.finance.index'), active: route().current('admin.finance.*') });
        if (can('payouts.manage') || can('finance.view')) items.push({ label: 'Payouts', href: route('admin.payouts.index'), active: route().current('admin.payouts.*') });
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
