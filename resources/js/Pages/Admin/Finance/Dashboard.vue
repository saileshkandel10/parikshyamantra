<script setup>
import { inject } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import StatCard from '@/Components/StatCard.vue';
const props = defineProps({ stats: Object, topProducts: Array, topTeachers: Array });
const route = inject('route');
const fmt = (n) => 'NPR ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
</script>
<template>
<Head title="Finance dashboard" /><AdminLayout>
<PageHeader icon="wallet" title="Finance dashboard" subtitle="Centralized commerce: manual proof verification is primary; gateways activate with merchant credentials." />
<div class="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
<StatCard label="Revenue today" :value="fmt(stats.revenue_today)" />
<StatCard label="Revenue this month" :value="fmt(stats.revenue_month)" />
<StatCard label="Revenue total (paid)" :value="fmt(stats.revenue_total)" />
<StatCard label="Pending proofs" :value="stats.pending_proofs" />
<StatCard label="Pending refunds" :value="stats.pending_refunds" />
<StatCard label="Pending payouts" :value="stats.pending_payouts" />
</div>
<div class="mb-4 flex flex-wrap gap-3 text-sm font-semibold">
<Link class="text-primary" :href="route('admin.finance.proofs')">Verify payment proofs</Link>
<Link class="text-primary" :href="route('admin.finance.orders')">Orders</Link>
<Link class="text-primary" :href="route('admin.finance.refunds')">Refunds</Link>
<Link class="text-primary" :href="route('admin.finance.ledger')">Ledger</Link>
<Link class="text-primary" :href="route('admin.finance.reports')">Reports</Link>
</div>
<div class="grid gap-4 lg:grid-cols-3">
<AppCard><h2 class="mb-2 font-bold text-heading">Orders by status</h2>
<ul class="space-y-1 text-sm"><li v-for="(c,s) in stats.orders_by_status" :key="s" class="flex justify-between capitalize"><span>{{ s.replace('_',' ') }}</span><strong>{{ c }}</strong></li></ul></AppCard>
<AppCard><h2 class="mb-2 font-bold text-heading">Top products</h2>
<ul class="space-y-1 text-sm"><li v-for="p in topProducts" :key="p.title_snapshot" class="flex justify-between gap-2"><span class="truncate">{{ p.title_snapshot }} ({{ p.sales }})</span><strong>{{ fmt(p.revenue) }}</strong></li>
<li v-if="!topProducts.length">No paid sales yet.</li></ul></AppCard>
<AppCard><h2 class="mb-2 font-bold text-heading">Top teachers (earnings)</h2>
<ul class="space-y-1 text-sm"><li v-for="t in topTeachers" :key="t.name" class="flex justify-between"><span>{{ t.name }}</span><strong>{{ fmt(t.total) }}</strong></li>
<li v-if="!topTeachers.length">No teacher earnings yet.</li></ul></AppCard>
</div></AdminLayout></template>
