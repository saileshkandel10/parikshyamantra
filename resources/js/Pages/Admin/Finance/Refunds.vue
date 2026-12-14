<script setup>
import { inject } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppPagination from '@/Components/AppPagination.vue';
const props = defineProps({ refunds: Object, canRefund: Boolean });
const route = inject('route');
const fmt = (n) => 'NPR ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
const process = (x) => { if (confirm('Process refund ' + fmt(x.amount) + '? Access is revoked and ledger reversed. Transfer the money back manually / via provider.'))
  router.post(route('admin.finance.refunds.process', x.id), {}, { preserveScroll: true }); };
const reject = (x) => { const notes = prompt('Rejection reason:'); if (!notes) return;
  router.post(route('admin.finance.refunds.reject', x.id), { notes }, { preserveScroll: true }); };
</script>
<template>
<Head title="Refunds" /><AdminLayout>
<PageHeader title="Refund requests" subtitle="Processing revokes access and writes ledger reversals including teacher earnings." />
<AppCard class="!p-0 overflow-hidden"><ul class="divide-y divide-line">
<li v-for="x in refunds.data" :key="x.id" class="flex flex-wrap justify-between gap-3 px-4 py-3">
<div><Link :href="route('admin.finance.orders.show', x.order_id)" class="font-medium text-heading hover:text-primary">{{ x.order_number }}</Link>
<p class="text-[13px]">{{ x.buyer }}<span v-if="x.item"> · {{ x.item }}</span> · {{ x.created_at }}</p>
<p class="text-sm">{{ x.reason }}</p><p v-if="x.notes" class="text-[13px] text-red-600">{{ x.notes }}</p></div>
<div class="flex items-center gap-2"><strong class="text-heading">{{ fmt(x.amount) }}</strong>
<template v-if="canRefund && x.status==='requested'">
<AppButton size="sm" @click="process(x)">Process</AppButton>
<AppButton size="sm" variant="outline" @click="reject(x)">Reject</AppButton></template>
<AppBadge v-else class="capitalize">{{ x.status }}</AppBadge></div></li>
<li v-if="!refunds.data.length" class="px-4 py-6 text-sm">No refund requests.</li></ul></AppCard>
<AppPagination :links="refunds.links" class="mt-5" />
</AdminLayout></template>
