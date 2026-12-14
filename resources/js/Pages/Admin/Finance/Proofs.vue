<script setup>
import { inject } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppPagination from '@/Components/AppPagination.vue';
const props = defineProps({ proofs: Object, status: String });
const route = inject('route');
const fmt = (n) => 'NPR ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
const rejectForms = {};
const reject = (p) => { const notes = prompt('Rejection reason (shown to buyer):'); if (!notes) return;
  router.post(route('admin.finance.proofs.reject', p.id), { notes }, { preserveScroll: true }); };
const approve = (p) => { if (confirm('Verify payment of ' + fmt(p.order_total) + ' and grant access?'))
  router.post(route('admin.finance.proofs.approve', p.id), {}, { preserveScroll: true }); };
</script>
<template>
<Head title="Payment proof verification" /><AdminLayout>
<PageHeader title="Payment proof verification" subtitle="Check the proof against your bank/eSewa/Khalti statement. Approve only full payment — access, invoice and teacher earnings are created automatically." />
<div class="mb-4 flex gap-3 text-sm font-semibold">
<Link v-for="s in ['pending','approved','rejected']" :key="s" class="capitalize"
:class="status===s?'text-primary':'text-body'" :href="route('admin.finance.proofs',{status:s})">{{ s }}</Link></div>
<AppCard class="!p-0 overflow-hidden"><ul class="divide-y divide-line">
<li v-for="p in proofs.data" :key="p.id" class="flex flex-wrap justify-between gap-3 px-4 py-3">
<div><Link :href="route('admin.finance.orders.show', p.order_id)" class="font-medium text-heading hover:text-primary">{{ p.order_number }}</Link>
<p class="text-[13px]">{{ p.buyer }} · {{ p.buyer_email }} · {{ p.created_at }}</p>
<p class="text-[13px]">Claimed {{ fmt(p.amount_claimed) }} / order total {{ fmt(p.order_total) }}
<span v-if="p.reference">· ref {{ p.reference }}</span>
<span v-if="p.amount_claimed !== p.order_total" class="font-semibold text-red-600"> · AMOUNT MISMATCH</span></p>
<p v-if="p.notes" class="text-[13px] text-red-600">{{ p.notes }}</p></div>
<div class="flex items-center gap-2">
<a class="font-semibold text-primary" :href="route('commerce.proof.file', p.id)">View proof</a>
<template v-if="p.status==='pending'">
<AppButton size="sm" @click="approve(p)">Approve</AppButton>
<AppButton size="sm" variant="outline" @click="reject(p)">Reject</AppButton></template>
<AppBadge v-else class="capitalize">{{ p.status }}</AppBadge></div></li>
<li v-if="!proofs.data.length" class="px-4 py-6 text-sm">No {{ status }} proofs.</li></ul></AppCard>
<AppPagination :links="proofs.links" class="mt-5" />
</AdminLayout></template>
