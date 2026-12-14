<script setup>
import { inject, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppSelect from '@/Components/AppSelect.vue';
import StatCard from '@/Components/StatCard.vue';
const props = defineProps({ orders: Object, paidTotal: Number, filters: Object });
const route = inject('route');
const status = ref(props.filters.status ?? '');
function apply() {
    router.get(route('admin.orders.index'), { status: status.value || undefined }, { preserveState: true, replace: true });
}
const fmt = (d) => d ? new Date(d).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—';
</script>
<template>
    <Head title="Orders" />
    <AdminLayout>
        <PageHeader title="Orders" subtitle="Read-only until the payments phase adds checkout and gateways." />
        <div class="mb-6 grid gap-4 sm:grid-cols-2">
            <StatCard label="Paid revenue (NPR)" :value="paidTotal" note="Sum of paid orders" />
            <form class="flex items-end gap-2" @submit.prevent="apply">
                <div class="flex-1">
                    <AppSelect v-model="status" label="Status"
                        :options="[{ value: '', label: 'All statuses' }, { value: 'pending', label: 'Pending' }, { value: 'paid', label: 'Paid' }, { value: 'failed', label: 'Failed' }, { value: 'refunded', label: 'Refunded' }, { value: 'cancelled', label: 'Cancelled' }]" />
                </div>
                <AppButton type="submit" variant="outline">Filter</AppButton>
            </form>
        </div>
        <AppEmptyState v-if="!orders.data.length" title="No orders yet" description="Orders appear here once payments are enabled." />
        <AppCard v-else class="!p-0 overflow-hidden">
            <ul class="divide-y divide-line">
                <li v-for="o in orders.data" :key="o.id" class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <div class="min-w-0">
                        <p class="truncate font-medium text-heading">{{ o.item_title ?? o.item_type }}</p>
                        <p class="text-[13px]">{{ o.order_number }} · {{ o.user?.name }} · {{ fmt(o.created_at) }}</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="font-semibold text-heading">{{ o.currency }} {{ o.amount }}</span>
                        <AppBadge class="capitalize">{{ o.status }}</AppBadge>
                    </div>
                </li>
            </ul>
        </AppCard>
        <AppPagination :links="orders.links" class="mt-5" />
    </AdminLayout>
</template>
