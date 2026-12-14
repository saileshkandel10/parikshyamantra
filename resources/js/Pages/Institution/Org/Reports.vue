<script setup>
import { inject } from 'vue';
import { Head } from '@inertiajs/vue3';
import InstitutionLayout from '@/Layouts/InstitutionLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';

defineProps({
    organization: { type: Object, required: true },
    canExport: { type: Boolean, default: false },
});
const route = inject('route');
const reports = [
    { type: 'students', title: 'Students', description: 'Name, email, groups, average score and attendance for every student.' },
    { type: 'attendance', title: 'Attendance', description: 'Every attendance record with date, session, group and status.' },
    { type: 'results', title: 'Test results', description: 'Scores and pass status for this institution’s tests.' },
    { type: 'progress', title: 'Course progress', description: 'Enrollments and progress percent for institution courses.' },
];
</script>

<template>
    <Head :title="`${organization.name} reports`" />
    <InstitutionLayout>
        <PageHeader title="Reports & exports" subtitle="CSV files scoped to this institution only. Nepali text opens correctly in Excel." />
        <p v-if="!canExport" class="mb-6 rounded-2xl border border-line bg-white p-4 text-sm text-body">
            You can view reports but exporting needs the reports.export permission. Ask an institution admin.
        </p>
        <div class="grid gap-4 sm:grid-cols-2">
            <AppCard v-for="report in reports" :key="report.type">
                <h3>{{ report.title }}</h3>
                <p class="mt-1 text-sm text-body">{{ report.description }}</p>
                <AppButton v-if="canExport" class="mt-4" variant="outline"
                    :href="route('institution.org.reports.export', [organization.slug, report.type])">
                    Download CSV
                </AppButton>
            </AppCard>
        </div>
    </InstitutionLayout>
</template>
