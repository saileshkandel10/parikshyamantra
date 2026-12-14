<script setup>
import { Head } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import StatCard from '@/Components/StatCard.vue';
defineProps({ activities: Object, streak: Number, last30Days: Array });
const fmt = (d) => d ? new Date(d).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
</script>
<template>
    <Head title="Learning history" />
    <StudentLayout>
        <PageHeader title="Learning history" subtitle="Your study activity and streak (Nepal time)." />
        <div class="grid gap-4 sm:grid-cols-2">
            <StatCard label="Current study streak" :value="`${streak} day${streak === 1 ? '' : 's'}`" />
            <AppCard>
                <p class="text-sm font-medium">Last 30 days</p>
                <div class="mt-3 flex flex-wrap gap-1.5">
                    <span v-for="d in last30Days" :key="d.date" :title="d.label"
                        class="flex h-7 w-7 items-center justify-center rounded-lg text-[10px] font-bold"
                        :class="d.active ? 'bg-primary text-white' : 'bg-primary-light/40 text-body'">
                        {{ d.date.slice(8) }}
                    </span>
                </div>
                <p class="mt-2 text-[13px]">Highlighted days had learning activity.</p>
            </AppCard>
        </div>
        <section class="mt-8">
            <h2 class="mb-3 text-xl">Activity</h2>
            <AppEmptyState v-if="!activities.data.length" title="No activity yet"
                description="Enroll in a course, watch a lesson or attempt a test to start your history." />
            <AppCard v-else class="!p-0 overflow-hidden">
                <ul class="divide-y divide-line">
                    <li v-for="a in activities.data" :key="a.id" class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                        <span class="font-medium capitalize text-heading">{{ a.type.replaceAll('_', ' ') }}</span>
                        <span class="text-[13px]">{{ fmt(a.occurred_at) }}</span>
                    </li>
                </ul>
            </AppCard>
            <AppPagination :links="activities.links" class="mt-5" />
        </section>
    </StudentLayout>
</template>
