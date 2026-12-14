<script setup>
import { inject } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppPagination from '@/Components/AppPagination.vue';
defineProps({ transactions: Object });
const route = inject('route');
const fmt = (n) => 'NPR ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
</script>
<template>
<Head title="Payment transactions" /><AdminLayout>
<PageHeader title="Payment transactions" subtitle="Manual and gateway transactions. Duplicate provider callbacks are idempotent." />
<AppCard class="!p-0 overflow-x-auto"><table class="w-full min-w-[640px] text-sm">
<thead><tr class="border-b border-line text-left"><th class="px-4 py-2">Provider</th><th class="px-4 py-2">Transaction</th><th class="px-4 py-2">Order</th><th class="px-4 py-2 text-right">Amount</th><th class="px-4 py-2">Status</th><th class="px-4 py-2">Verified</th></tr></thead>
<tbody><tr v-for="t in transactions.data" :key="t.id" class="border-b border-line">
<td class="px-4 py-2 capitalize">{{ t.provider }}</td><td class="px-4 py-2">{{ t.provider_txn_id ?? '—' }}</td>
<td class="px-4 py-2"><Link class="text-primary" :href="route('admin.finance.orders.show', t.order_id)">{{ t.order_number }}</Link></td>
<td class="px-4 py-2 text-right">{{ fmt(t.amount) }}</td>
<td class="px-4 py-2"><AppBadge class="capitalize">{{ t.status }}</AppBadge></td>
<td class="px-4 py-2">{{ t.verified_at ?? '—' }}</td></tr>
<tr v-if="!transactions.data.length"><td colspan="6" class="px-4 py-6">No transactions yet.</td></tr></tbody></table></AppCard>
<AppPagination :links="transactions.links" class="mt-5" />
</AdminLayout></template>
