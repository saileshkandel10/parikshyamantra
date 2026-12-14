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
        { label: 'Dashboard', icon: 'dashboard', href: route('admin.dashboard'), active: route().current('admin.dashboard') },
        ...(can('analytics.view') ? [{ label: 'Platform analytics', icon: 'chart-line', href: route('admin.analytics'), active: route().current('admin.analytics*') }] : []),
        ...(can('ai.manage') ? [{ label: 'AI settings', icon: 'sparkles', href: route('admin.ai-settings'), active: route().current('admin.ai-settings*') }] : []),
        ...(can('ai.generate-questions') ? [{ label: 'AI draft questions', icon: 'sparkles', href: route('admin.ai-questions.index'), active: route().current('admin.ai-questions.*') }] : []),
    ];

    if (can('users.view')) {
        items.push({ label: 'Users', icon: 'users', href: route('admin.users.index'), active: route().current('admin.users.*') });
    }
    if (can('teacher-applications.review')) {
        items.push({ label: 'Teacher applications', icon: 'graduation-cap', href: route('admin.teacher-applications.index'), active: route().current('admin.teacher-applications.*') });
    }
    if (can('institution-applications.review')) {
        items.push({ label: 'Institution applications', icon: 'building', href: route('admin.institution-applications.index'), active: route().current('admin.institution-applications.*') });
    }
    if (can('organizations.view')) {
        items.push({ label: 'Organizations', icon: 'building', href: route('admin.organizations.index'), active: route().current('admin.organizations.*') });
    }
    if (can('institutions.view')) {
        items.push({ heading: true, label: 'Institutions' });
        items.push({ label: 'Institutions & verification', icon: 'shield', href: route('admin.institutions.index'), active: route().current('admin.institutions.*') });
        if (can('subscriptions.manage')) items.push({ label: 'Subscription plans', icon: 'refresh', href: route('admin.subscription-plans.index'), active: route().current('admin.subscription-plans.*') });
        if (can('invoices.manage')) items.push({ label: 'Institution invoices', icon: 'receipt', href: route('admin.institution-invoices.index'), active: route().current('admin.institution-invoices.*') });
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
        const directoryIcons = { Categories: 'layers', 'Exam Organizations': 'landmark', Examinations: 'clipboard-list', 'Levels & Positions': 'layers', 'Syllabus Versions': 'list-checks', Subjects: 'book', Topics: 'list', Subtopics: 'list', 'Syllabus Items': 'list-checks', References: 'link' };
        for (const [label, name, pattern] of directoryItems) {
            items.push({ label, icon: directoryIcons[label], href: route(name), active: route().current(pattern) });
        }
        items.push({ heading: true, label: 'Administration' });
    }
    if (can('questions.view') || can('questions.create') || can('questions.review')) {
        items.push({ heading: true, label: 'Question Bank' });
        items.push({ label: 'Questions', icon: 'help-circle', href: route('admin.questions.index'), active: route().current('admin.questions.index') || route().current('admin.questions.show') || route().current('admin.questions.create') || route().current('admin.questions.edit') });
        if (can('questions.create')) {
            items.push({ label: 'New question', icon: 'plus', href: route('admin.questions.create'), active: false });
            items.push({ label: 'Passages', icon: 'book-open', href: route('admin.passages.index'), active: route().current('admin.passages.*') });
        }
        if (can('questions.review')) {
            items.push({ label: 'Review queue', icon: 'eye', href: route('admin.questions.review-queue'), active: route().current('admin.questions.review-queue') });
        }
        if (can('questions.import')) {
            items.push({ label: 'Import questions', icon: 'upload', href: route('admin.questions.import'), active: route().current('admin.questions.import') });
        }
        items.push({ heading: true, label: 'Administration' });
    }
    if (can('tests.view') || can('tests.create') || can('tests.review')) {
        items.push({ heading: true, label: 'Examination Engine' });
        items.push({ label: 'Tests', icon: 'clipboard-check', href: route('admin.tests.index'), active: route().current('admin.tests.*') });
        if (can('tests.create')) items.push({ label: 'New test', icon: 'plus', href: route('admin.tests.create'), active: false });
        if (can('tests.reevaluate.manage')) items.push({ label: 'Re-evaluations', icon: 'refresh', href: route('admin.reevaluations.index'), active: route().current('admin.reevaluations.*') });
        items.push({ heading: true, label: 'Administration' });
    }
    if (can('courses.view') || can('courses.manage') || can('materials.view') || can('certificates.view') || can('orders.view') || can('finance.view')) {
        items.push({ heading: true, label: 'Learning' });
        if (can('courses.view') || can('courses.manage')) items.push({ label: 'Courses', icon: 'play-circle', href: route('admin.courses.index'), active: route().current('admin.courses.*') });
        if (can('materials.view') || can('materials.manage')) items.push({ label: 'Study materials', icon: 'folder', href: route('admin.materials.index'), active: route().current('admin.materials.*') });
        if (can('certificates.view') || can('certificates.manage')) items.push({ label: 'Certificates', icon: 'award', href: route('admin.certificates.index'), active: route().current('admin.certificates.*') });
        if (can('orders.view') || can('finance.view')) items.push({ label: 'Orders', icon: 'shopping-cart', href: route('admin.orders.index'), active: route().current('admin.orders.*') });
        if (can('courses.review')) items.push({ label: 'Course reviews', icon: 'eye', href: route('admin.course-reviews.index'), active: route().current('admin.course-reviews.*') });
        if (can('courses.review')) items.push({ label: 'Teachers', icon: 'graduation-cap', href: route('admin.teachers.index'), active: route().current('admin.teachers.*') });
        if (can('assignments.manage')) items.push({ label: 'Assignments', icon: 'file-text', href: route('admin.assignments.index'), active: route().current('admin.assignments.*') });
        if (can('live-classes.manage')) items.push({ label: 'Live classes', icon: 'radio', href: route('admin.live-classes.index'), active: route().current('admin.live-classes.*') });
        if (can('finance.view') || can('commission.manage')) items.push({ label: 'Commission rules', icon: 'percent', href: route('admin.commission-rules.index'), active: route().current('admin.commission-rules.*') });
        if (can('finance.view')) {
            items.push({ heading: true, label: 'Commerce & Finance' });
            items.push({ label: 'Finance dashboard', icon: 'wallet', href: route('admin.finance.dashboard'), active: route().current('admin.finance.dashboard') });
            items.push({ label: 'Commerce orders', icon: 'shopping-cart', href: route('admin.finance.orders'), active: route().current('admin.finance.orders*') });
            if (can('finance.verify')) items.push({ label: 'Payment proofs', icon: 'file-check', href: route('admin.finance.proofs'), active: route().current('admin.finance.proofs') });
            items.push({ label: 'Refunds', icon: 'refresh', href: route('admin.finance.refunds'), active: route().current('admin.finance.refunds') });
            items.push({ label: 'Transactions', icon: 'credit-card', href: route('admin.finance.transactions'), active: route().current('admin.finance.transactions') });
            items.push({ label: 'Ledger', icon: 'book', href: route('admin.finance.ledger'), active: route().current('admin.finance.ledger') });
            if (can('finance.reports')) items.push({ label: 'Revenue reports', icon: 'chart-bar', href: route('admin.finance.reports'), active: route().current('admin.finance.reports') });
            if (can('finance.manage')) {
                items.push({ label: 'Packages', icon: 'package', href: route('admin.finance.packages'), active: route().current('admin.finance.packages') });
                items.push({ label: 'Coupons', icon: 'percent', href: route('admin.finance.coupons'), active: route().current('admin.finance.coupons') });
                items.push({ label: 'Student plans', icon: 'users', href: route('admin.finance.student-plans'), active: route().current('admin.finance.student-plans') });
            }
            if (can('finance.settings')) items.push({ label: 'Finance settings', icon: 'settings', href: route('admin.finance.settings'), active: route().current('admin.finance.settings') });
            items.push({ label: 'Manual orders & ledger', icon: 'wallet', href: route('admin.finance.index'), active: route().current('admin.finance.index') });
        }
        if (can('payouts.manage') || can('finance.view')) items.push({ label: 'Payouts', icon: 'wallet', href: route('admin.payouts.index'), active: route().current('admin.payouts.*') });
        items.push({ heading: true, label: 'Administration' });
    }
    if (can('content.view') || can('content.manage')) {
        items.push({ heading: true, label: 'Content & Communication' });
        for (const [label, type, icon] of [['Pages','pages','file-text'],['Articles','articles','newspaper'],['Notices','notices','megaphone'],['Study resources','materials','folder'],['Homepage banners','banners','image']]) {
            items.push({ label, icon, href: route('admin.content.index', type), active: route().current('admin.content.*') && window.location.pathname.includes('/content/' + type) });
        }
        if (can('content.manage')) {
            items.push({ label: 'Navigation menus', icon: 'menu', href: route('admin.content.menus'), active: route().current('admin.content.menus*') });
            items.push({ label: 'Content categories', icon: 'layers', href: route('admin.content.categories'), active: route().current('admin.content.categories*') });
        }
        if (can('communication.manage')) items.push({ label: 'Communication', icon: 'message', href: route('admin.communication'), active: route().current('admin.communication*') });
    }
    if (can('roles.view')) {
        items.push({ label: 'Roles', icon: 'shield', href: route('admin.roles.index'), active: route().current('admin.roles.*') });
    }
    if (can('permissions.view')) {
        items.push({ label: 'Permissions', icon: 'key', href: route('admin.permissions.index'), active: route().current('admin.permissions.*') });
    }
    if (can('audit.view')) {
        items.push({ label: 'Audit logs', icon: 'history', href: route('admin.audit.index'), active: route().current('admin.audit.*') });
    }

    items.push({ label: 'My profile', icon: 'user', href: route('profile.show'), active: route().current('profile.*') });

    return items;
});
</script>

<template>
    <DashboardShell area-label="Admin" :nav-items="navItems">
        <slot />
    </DashboardShell>
</template>
