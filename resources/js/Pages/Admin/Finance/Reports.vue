<script setup>
import { inject } from 'vue';
import { Head } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
defineProps({ byDay: Array, byType: Array, byTeacher: Array, byCoupon: Array });
const route = inject('route');
const fmt = (n) => 'NPR ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
</script>
<template>
<Head title="Revenue reports" /><AdminLayout>
<PageHeader title="Revenue reports" subtitle="Paid orders only." />
<a class="mb-4 inline-flex min-h-[44px] items-center rounded-xl border border-line bg-white px-5 font-semibold text-heading"
:href="route('admin.finance.reports', { export: 1 })">Export revenue by day (CSV)</a>
<div class="grid gap-4 lg:grid-cols-2">
<AppCard><h2 class="mb-2 font-bold text-heading">Revenue by day (30 days)</h2>
<ul class="space-y-1 text-sm"><li v-for="d in byDay" :key="d.day" class="flex justify-between"><span>{{ d.day }} · {{ d.orders }} orders</span><strong>{{ fmt(d.revenue) }}</strong></li>
<li v-if="!byDay.length">No paid orders in the last 30 days.</li></ul></AppCard>
<AppCard><h2 class="mb-2 font-bold text-heading">Revenue by product type</h2>
<ul class="space-y-1 text-sm"><li v-for="t in byType" :key="t.item_type" class="flex justify-between capitalize"><span>{{ t.item_type.replace('_',' ') }} · {{ t.sales }} sales</span><strong>{{ fmt(t.revenue) }}</strong></li>
<li v-if="!byType.length">No sales yet.</li></ul></AppCard>
<AppCard><h2 class="mb-2 font-bold text-heading">Teacher earnings</h2>
<ul class="space-y-1 text-sm"><li v-for="t in byTeacher" :key="t.name" class="flex justify-between"><span>{{ t.name }}</span><strong>{{ fmt(t.total) }}</strong></li>
<li v-if="!byTeacher.length">No teacher earnings yet.</li></ul></AppCard>
<AppCard><h2 class="mb-2 font-bold text-heading">Coupon usage</h2>
<ul class="space-y-1 text-sm"><li v-for="c in byCoupon" :key="c.code" class="flex justify-between"><span>{{ c.code }} · {{ c.uses }} uses</span><strong>-{{ fmt(c.discount) }}</strong></li>
<li v-if="!byCoupon.length">No coupon redemptions yet.</li></ul></AppCard>
</div></AdminLayout></template>
