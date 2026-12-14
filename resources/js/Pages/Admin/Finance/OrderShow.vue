<script setup>
import { inject } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
const props = defineProps({ order: Object, buyer: Object, transactions: Array, canVerify: Boolean, canRefund: Boolean });
const route = inject('route');
const fmt = (n) => props.order.currency + ' ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
</script>
<template>
<Head :title="'Order ' + order.order_number" /><AdminLayout>
<PageHeader :title="'Order ' + order.order_number" :subtitle="(buyer?.name ?? '') + ' · ' + (buyer?.email ?? '')" />
<div class="grid gap-4 lg:grid-cols-3"><div class="space-y-4 lg:col-span-2">
<AppCard class="!p-0 overflow-hidden"><ul class="divide-y divide-line">
<li v-for="i in order.items" :key="i.id" class="flex justify-between px-4 py-3">
<div><p class="font-medium text-heading">{{ i.title }}</p><p class="text-[13px] capitalize">{{ i.type.replace('_',' ') }} · {{ i.fulfillment_status }}</p></div>
<strong class="text-heading">{{ fmt(i.total) }}</strong></li></ul>
<dl class="space-y-1 border-t border-line px-4 py-3 text-sm">
<div class="flex justify-between"><dt>Subtotal</dt><dd>{{ fmt(order.subtotal) }}</dd></div>
<div v-if="order.discount" class="flex justify-between"><dt>Discount</dt><dd>-{{ fmt(order.discount) }}</dd></div>
<div v-if="order.tax" class="flex justify-between"><dt>Tax</dt><dd>{{ fmt(order.tax) }}</dd></div>
<div class="flex justify-between font-bold text-heading"><dt>Total</dt><dd>{{ fmt(order.total) }}</dd></div></dl></AppCard>
<AppCard v-if="order.proofs.length"><h2 class="mb-2 font-bold text-heading">Payment proofs</h2>
<ul class="space-y-2 text-sm"><li v-for="p in order.proofs" :key="p.id" class="flex flex-wrap items-center justify-between gap-2">
<span>{{ p.created_at }} · claimed {{ fmt(p.amount_claimed) }}<span v-if="p.reference"> · {{ p.reference }}</span></span>
<span class="flex gap-2"><a class="font-semibold text-primary" :href="route('commerce.proof.file', p.id)">View file</a>
<AppBadge class="capitalize">{{ p.status }}</AppBadge></span></li></ul>
<Link v-if="canVerify" class="mt-3 inline-block font-semibold text-primary" :href="route('admin.finance.proofs')">Open verification queue</Link></AppCard>
<AppCard v-if="transactions.length"><h2 class="mb-2 font-bold text-heading">Payment transactions</h2>
<ul class="space-y-1 text-sm"><li v-for="t in transactions" :key="t.id" class="flex justify-between">
<span class="capitalize">{{ t.provider }} · {{ t.provider_txn_id ?? '—' }}</span>
<span>{{ fmt(t.amount) }} · {{ t.status }}</span></li></ul></AppCard>
</div>
<AppCard class="h-fit"><p class="text-sm">Status</p>
<AppBadge class="mt-1 capitalize">{{ order.status.replace('_',' ') }}</AppBadge>
<p v-if="order.paid_at" class="mt-2 text-sm">Paid {{ order.paid_at }}</p>
<Link v-if="order.invoice" :href="route('student.invoices.show', order.invoice.id)" class="mt-3 block font-semibold text-primary">Invoice {{ order.invoice.invoice_number }}</Link>
</AppCard></div></AdminLayout></template>
