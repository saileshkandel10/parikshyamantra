<script setup>
import { inject, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';

const props = defineProps({
    applications: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
});

const route = inject('route');
const status = ref(props.filters.status ?? '');

function applyFilter() {
    router.get(route('admin.institution-applications.index'), {
        status: status.value || undefined,
    }, { preserveState: true, preserveScroll: true });
}

function statusVariant(value) {
    return { pending: 'accent', approved: 'success', rejected: 'neutral' }[value] ?? 'primary';
}
</script>

<template>
    <Head title="Institution applications" />

    <AdminLayout>
        <PageHeader title="Institution applications" subtitle="Review institutions and consultancies joining the platform." />

        <AppCard class="mb-6">
            <form class="flex flex-wrap items-end gap-4" @submit.prevent="applyFilter">
                <AppSelect
                    v-model="status"
                    label="Status"
                    class="w-full sm:w-56"
                    :options="[
                        { value: 'pending', label: 'Pending' },
                        { value: 'approved', label: 'Approved' },
                        { value: 'rejected', label: 'Rejected' },
                    ]"
                >
                    <option value="">All statuses</option>
                </AppSelect>
                <AppButton type="submit">Filter</AppButton>
            </form>
        </AppCard>

        <AppCard :padded="false">
            <AppEmptyState
                v-if="applications.data.length === 0"
                title="No institution applications"
                description="Applications submitted by users will appear here for review."
            />
            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-line text-[12px] uppercase tracking-wide">
                            <th class="px-5 py-3.5 font-bold">Organization</th>
                            <th class="px-5 py-3.5 font-bold">Applicant</th>
                            <th class="px-5 py-3.5 font-bold">District</th>
                            <th class="px-5 py-3.5 font-bold">Status</th>
                            <th class="px-5 py-3.5 font-bold"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="application in applications.data" :key="application.id">
                            <td class="px-5 py-3.5">
                                <p class="font-semibold text-heading">{{ application.organization_name }}</p>
                                <p class="text-[13px] capitalize">{{ application.type }}</p>
                            </td>
                            <td class="px-5 py-3.5">
                                <p class="text-heading">{{ application.applicant.name }}</p>
                                <p class="text-[13px]">{{ application.applicant.email }}</p>
                            </td>
                            <td class="px-5 py-3.5">{{ application.district ?? '—' }}</td>
                            <td class="px-5 py-3.5">
                                <AppBadge :variant="statusVariant(application.status)" class="capitalize">
                                    {{ application.status }}
                                </AppBadge>
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <Link
                                    :href="route('admin.institution-applications.show', application.id)"
                                    class="inline-flex min-h-[44px] items-center font-semibold text-primary hover:text-primary-dark"
                                >
                                    Review →
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="applications.data.length" class="border-t border-line px-5 py-4">
                <AppPagination :links="applications.links" />
            </div>
        </AppCard>
    </AdminLayout>
</template>
