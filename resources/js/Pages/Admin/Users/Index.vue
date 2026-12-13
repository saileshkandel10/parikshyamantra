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
    users: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    roles: { type: Array, default: () => [] },
    canCreate: { type: Boolean, default: false },
});

const route = inject('route');

const search = ref(props.filters.search ?? '');
const role = ref(props.filters.role ?? '');
const status = ref(props.filters.status ?? '');

function applyFilters() {
    router.get(route('admin.users.index'), {
        search: search.value || undefined,
        role: role.value || undefined,
        status: status.value || undefined,
    }, { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <Head title="Users" />

    <AdminLayout>
        <PageHeader title="Users" subtitle="All platform accounts. A user may hold multiple roles.">
            <template v-if="canCreate" #actions>
                <AppButton :href="route('admin.users.create')">Create user</AppButton>
            </template>
        </PageHeader>

        <AppCard class="mb-6">
            <form class="grid gap-4 md:grid-cols-[1fr_220px_180px_auto] md:items-end" @submit.prevent="applyFilters">
                <AppInput v-model="search" label="Search" placeholder="Name, email or mobile" />
                <AppSelect v-model="role" label="Role" :options="roles">
                    <option value="">All roles</option>
                </AppSelect>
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
                v-if="users.data.length === 0"
                title="No users found"
                description="Try adjusting the search or filters."
            />
            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-line text-[12px] uppercase tracking-wide">
                            <th class="px-5 py-3.5 font-bold">User</th>
                            <th class="px-5 py-3.5 font-bold">Roles</th>
                            <th class="px-5 py-3.5 font-bold">Status</th>
                            <th class="px-5 py-3.5 font-bold"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="user in users.data" :key="user.id">
                            <td class="px-5 py-3.5">
                                <p class="font-semibold text-heading">{{ user.name }}</p>
                                <p class="text-[13px]">{{ user.email }}<span v-if="user.phone"> · {{ user.phone }}</span></p>
                            </td>
                            <td class="px-5 py-3.5">
                                <span class="flex flex-wrap gap-1.5">
                                    <AppBadge v-for="userRole in user.roles" :key="userRole">{{ userRole }}</AppBadge>
                                    <span v-if="user.roles.length === 0" class="text-body">No roles</span>
                                </span>
                            </td>
                            <td class="px-5 py-3.5">
                                <AppBadge :variant="user.status === 'active' ? 'success' : 'accent'" class="capitalize">
                                    {{ user.status }}
                                </AppBadge>
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <Link
                                    :href="route('admin.users.show', user.id)"
                                    class="inline-flex min-h-[44px] items-center font-semibold text-primary hover:text-primary-dark"
                                >
                                    Manage →
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="users.data.length" class="border-t border-line px-5 py-4">
                <AppPagination :links="users.links" />
            </div>
        </AppCard>
    </AdminLayout>
</template>
