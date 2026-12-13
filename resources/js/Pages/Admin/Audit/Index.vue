<script setup>
import { inject, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';

const props = defineProps({
    logs: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
});

const route = inject('route');
const action = ref(props.filters.action ?? '');

function applyFilter() {
    router.get(route('admin.audit.index'), {
        action: action.value || undefined,
    }, { preserveState: true, preserveScroll: true });
}

function formatDate(value) {
    return value ? new Date(value).toLocaleString() : '—';
}

function summarize(values) {
    if (!values) return '—';
    return Object.entries(values)
        .map(([key, value]) => `${key}: ${Array.isArray(value) ? value.join(', ') : value}`)
        .join(' · ');
}
</script>

<template>
    <Head title="Audit logs" />

    <AdminLayout>
        <PageHeader title="Audit logs" subtitle="Sensitive identity actions: role changes, suspensions, application reviews, membership changes." />

        <AppCard class="mb-6">
            <form class="flex flex-wrap items-end gap-4" @submit.prevent="applyFilter">
                <AppInput
                    v-model="action"
                    label="Action contains"
                    placeholder="e.g. user.suspended"
                    class="w-full sm:w-72"
                />
                <AppButton type="submit">Filter</AppButton>
            </form>
        </AppCard>

        <AppCard :padded="false">
            <AppEmptyState
                v-if="logs.data.length === 0"
                title="No audit entries"
                description="Sensitive actions will be recorded here."
            />
            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[860px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-line text-[12px] uppercase tracking-wide">
                            <th class="px-5 py-3.5 font-bold">When</th>
                            <th class="px-5 py-3.5 font-bold">Action</th>
                            <th class="px-5 py-3.5 font-bold">Actor</th>
                            <th class="px-5 py-3.5 font-bold">Target</th>
                            <th class="px-5 py-3.5 font-bold">Change</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="log in logs.data" :key="log.id">
                            <td class="px-5 py-3.5 whitespace-nowrap">{{ formatDate(log.created_at) }}</td>
                            <td class="px-5 py-3.5 font-mono text-[13px] font-semibold text-heading">{{ log.action }}</td>
                            <td class="px-5 py-3.5">
                                <template v-if="log.actor">
                                    <p class="text-heading">{{ log.actor.name }}</p>
                                    <p class="text-[13px]">{{ log.ip_address ?? '' }}</p>
                                </template>
                                <span v-else>System</span>
                            </td>
                            <td class="px-5 py-3.5">
                                {{ log.auditable_type ? `${log.auditable_type} #${log.auditable_id}` : '—' }}
                            </td>
                            <td class="max-w-[320px] px-5 py-3.5 text-[13px]">
                                <span v-if="log.old_values" class="block">From: {{ summarize(log.old_values) }}</span>
                                <span v-if="log.new_values" class="block">To: {{ summarize(log.new_values) }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="logs.data.length" class="border-t border-line px-5 py-4">
                <AppPagination :links="logs.links" />
            </div>
        </AppCard>
    </AdminLayout>
</template>
