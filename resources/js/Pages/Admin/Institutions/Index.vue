<script setup>
import { inject, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';

const props = defineProps({
    organizations: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    canVerify: { type: Boolean, default: false },
});
const route = inject('route');
const search = ref(props.filters.search ?? '');
const status = ref(props.filters.verification_status ?? '');

function applyFilters() {
    router.get(route('admin.institutions.index'),
        { search: search.value || undefined, verification_status: status.value || undefined },
        { preserveState: true, replace: true });
}
function decide(org, decision) {
    const notes = prompt(`Mark "${org.name}" as ${decision}. Optional note for the owner:`);
    if (notes === null) return;
    router.post(route('admin.institutions.verify', org.id), { decision, notes }, { preserveScroll: true });
}
const variant = (s) => ({ verified: 'success', pending: 'accent', rejected: 'neutral', suspended: 'accent' }[s] ?? 'neutral');
</script>

<template>
    <Head title="Institutions" />
    <AdminLayout>
        <PageHeader title="Institutions & verification" subtitle="Verify, reject or suspend institutions. Verification assigns system roles and a Free trial subscription." />

        <AppCard :padded="false">
            <template #header>
                <div class="flex flex-wrap items-end gap-3">
                    <AppInput v-model="search" label="Search" placeholder="Name, slug or district" @keyup.enter="applyFilters" />
                    <AppSelect v-model="status" label="Verification"
                        :options="[{ value: '', label: 'All' }, { value: 'pending', label: 'Pending' }, { value: 'verified', label: 'Verified' }, { value: 'rejected', label: 'Rejected' }, { value: 'suspended', label: 'Suspended' }]"
                        @change="applyFilters" />
                    <AppButton variant="outline" @click="applyFilters">Filter</AppButton>
                </div>
            </template>

            <div v-if="organizations.data.length" class="overflow-x-auto">
                <table class="w-full min-w-[860px] text-left text-sm">
                    <thead><tr class="border-b border-line text-body">
                        <th class="px-5 py-3 font-semibold">Institution</th>
                        <th class="px-5 py-3 font-semibold">Owner</th>
                        <th class="px-5 py-3 font-semibold">Members</th>
                        <th class="px-5 py-3 font-semibold">Subscription</th>
                        <th class="px-5 py-3 font-semibold">Verification</th>
                        <th v-if="canVerify" class="px-5 py-3 font-semibold">Actions</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="org in organizations.data" :key="org.id" class="border-b border-line last:border-0">
                            <td class="px-5 py-3">
                                <p class="font-semibold text-heading">{{ org.name }}</p>
                                <p class="text-body">{{ org.slug }}<span v-if="org.district"> · {{ org.district }}</span></p>
                                <Link v-if="org.verification_status === 'verified' && org.is_public"
                                    :href="route('public.institutions.show', org.slug)" class="text-sm font-semibold text-primary">Public profile</Link>
                            </td>
                            <td class="px-5 py-3">
                                <p class="font-medium text-heading">{{ org.owner?.name ?? '—' }}</p>
                                <p class="text-body">{{ org.owner?.email }}</p>
                            </td>
                            <td class="px-5 py-3">{{ org.students }} students · {{ org.teachers }} teachers</td>
                            <td class="px-5 py-3 capitalize">
                                {{ org.subscription ? `${org.subscription.plan?.name_en} (${org.subscription.status})` : 'None' }}
                            </td>
                            <td class="px-5 py-3">
                                <AppBadge :variant="variant(org.verification_status)" class="capitalize">{{ org.verification_status }}</AppBadge>
                            </td>
                            <td v-if="canVerify" class="px-5 py-3">
                                <div class="flex flex-wrap gap-2">
                                    <AppButton v-if="org.verification_status !== 'verified'" size="sm" @click="decide(org, 'verified')">Verify</AppButton>
                                    <AppButton v-if="org.verification_status === 'pending'" size="sm" variant="outline" @click="decide(org, 'rejected')">Reject</AppButton>
                                    <AppButton v-if="org.verification_status !== 'suspended'" size="sm" variant="ghost" @click="decide(org, 'suspended')">Suspend</AppButton>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="p-5">
                <AppEmptyState title="No institutions found" description="Approved institution applications appear here." />
            </div>
        </AppCard>
        <AppPagination :links="organizations.links" class="mt-4" />
    </AdminLayout>
</template>
