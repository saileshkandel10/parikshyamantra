<script setup>
import { inject, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';

const props = defineProps({
    organizations: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
});

const route = inject('route');
const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? '');

function applyFilters() {
    router.get(route('admin.organizations.index'), {
        search: search.value || undefined,
        status: status.value || undefined,
    }, { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <Head title="Organizations" />

    <AdminLayout>
        <PageHeader title="Organizations" subtitle="Central oversight of institutions and consultancies on the platform." />

        <AppCard class="mb-6">
            <form class="grid gap-4 md:grid-cols-[1fr_200px_auto] md:items-end" @submit.prevent="applyFilters">
                <AppInput v-model="search" label="Search" placeholder="Name or district" />
                <AppSelect
                    v-model="status"
                    label="Status"
                    :options="[
                        { value: 'active', label: 'Active' },
                        { value: 'suspended', label: 'Suspended' },
                    ]"
                >
                    <option value="">All statuses</option>
                </AppSelect>
                <AppButton type="submit">Filter</AppButton>
            </form>
        </AppCard>

        <AppCard :padded="false">
            <AppEmptyState
                v-if="organizations.data.length === 0"
                title="No organizations yet"
                description="Approved institution applications will create organizations here."
            />
            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[820px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-line text-[12px] uppercase tracking-wide">
                            <th class="px-5 py-3.5 font-bold">Organization</th>
                            <th class="px-5 py-3.5 font-bold">Owner</th>
                            <th class="px-5 py-3.5 font-bold">Members</th>
                            <th class="px-5 py-3.5 font-bold">Status</th>
                            <th class="px-5 py-3.5 font-bold"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="org in organizations.data" :key="org.id">
                            <td class="px-5 py-3.5">
                                <p class="font-semibold text-heading">{{ org.name }}</p>
                                <p class="text-[13px] capitalize">
                                    {{ org.type }}<span v-if="org.district"> · {{ org.district }}</span> · /{{ org.slug }}
                                </p>
                            </td>
                            <td class="px-5 py-3.5">
                                <template v-if="org.owner">
                                    <p class="text-heading">{{ org.owner.name }}</p>
                                    <p class="text-[13px]">{{ org.owner.email }}</p>
                                </template>
                                <span v-else>—</span>
                            </td>
                            <td class="px-5 py-3.5">{{ org.members_count }}</td>
                            <td class="px-5 py-3.5">
                                <AppBadge :variant="org.status === 'active' ? 'success' : 'accent'" class="capitalize">
                                    {{ org.status }}
                                </AppBadge>
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <Link
                                    :href="route('institution.organizations.show', org.id)"
                                    class="inline-flex min-h-[44px] items-center font-semibold text-primary hover:text-primary-dark"
                                >
                                    View →
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="organizations.data.length" class="border-t border-line px-5 py-4">
                <AppPagination :links="organizations.links" />
            </div>
        </AppCard>
    </AdminLayout>
</template>
