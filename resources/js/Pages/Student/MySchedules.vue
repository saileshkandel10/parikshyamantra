<script setup>
import { Head } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';

defineProps({
    upcoming: { type: Array, default: () => [] },
    past: { type: Array, default: () => [] },
});
const fmtDate = (v) => (v ? new Date(v).toLocaleString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—');
</script>

<template>
    <Head title="Institution schedules" />
    <StudentLayout>
        <PageHeader title="Institution schedules" subtitle="Examinations scheduled by your institutions for your groups." />

        <AppCard :padded="false">
            <template #header><h3>Upcoming</h3></template>
            <ul v-if="upcoming.length" class="divide-y divide-line">
                <li v-for="s in upcoming" :key="s.id" class="px-5 py-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-sm font-semibold text-heading">{{ s.title }}</p>
                        <AppBadge :variant="s.status === 'scheduled' ? 'success' : 'neutral'" class="capitalize">{{ s.status }}</AppBadge>
                    </div>
                    <p class="mt-1 text-sm text-body">
                        {{ s.organization?.name }} · {{ fmtDate(s.starts_at) }} · {{ s.mode }}
                        <span v-if="s.venue">· {{ s.venue }}</span>
                        <span v-if="s.group">· {{ s.group.name_en }}</span>
                        <span v-if="s.test">· {{ s.test.title_en }}</span>
                    </p>
                    <p v-if="s.instructions" class="mt-2 text-sm text-body">{{ s.instructions }}</p>
                </li>
            </ul>
            <div v-else class="p-5">
                <AppEmptyState title="No upcoming schedules" description="Your institutions have not scheduled anything for your groups yet." />
            </div>
        </AppCard>

        <AppCard v-if="past.length" class="mt-6" :padded="false">
            <template #header><h3>Past</h3></template>
            <ul class="divide-y divide-line">
                <li v-for="s in past" :key="s.id" class="px-5 py-3">
                    <p class="text-sm font-semibold text-heading">{{ s.title }}</p>
                    <p class="text-sm text-body">{{ s.organization?.name }} · {{ fmtDate(s.starts_at) }}</p>
                </li>
            </ul>
        </AppCard>
    </StudentLayout>
</template>
