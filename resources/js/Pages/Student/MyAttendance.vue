<script setup>
import { Head } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import StatCard from '@/Components/StatCard.vue';

defineProps({
    records: { type: Array, default: () => [] },
    summary: { type: Object, required: true },
});
const fmtDate = (v) => (v ? new Date(v).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
</script>

<template>
    <Head title="My attendance" />
    <StudentLayout>
        <PageHeader title="My attendance" subtitle="Attendance marked by your institutions." />

        <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
            <StatCard label="Attendance" :value="summary.percent !== null ? `${summary.percent}%` : 'No records'" />
            <StatCard label="Present / late" :value="summary.present" />
            <StatCard label="Absent" :value="summary.absent" />
            <StatCard label="Sessions" :value="summary.total" />
        </div>

        <AppCard class="mt-6" :padded="false">
            <ul v-if="records.length" class="divide-y divide-line">
                <li v-for="record in records" :key="record.id" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                    <div>
                        <p class="text-sm font-semibold text-heading">{{ record.session?.title }}</p>
                        <p class="text-sm text-body">
                            {{ record.session?.organization?.name }} · {{ fmtDate(record.session?.session_date) }}
                            <span v-if="record.remarks">· {{ record.remarks }}</span>
                        </p>
                    </div>
                    <AppBadge :variant="['present', 'late'].includes(record.status) ? 'success' : 'accent'" class="capitalize">
                        {{ record.status }}
                    </AppBadge>
                </li>
            </ul>
            <div v-else class="p-5">
                <AppEmptyState title="No attendance records" description="When your institution marks attendance, it will appear here." />
            </div>
        </AppCard>
    </StudentLayout>
</template>
