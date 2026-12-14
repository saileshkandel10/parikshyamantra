<script setup>
import { inject, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppButton from '@/Components/AppButton.vue';
const props = defineProps({ orders: Object, filters: Object });
const route = inject('route');
const status = ref(props.filters.status ?? ''); const search = ref(props.filters.search ?? '');
const fmt = (n) => 'NPR ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
const apply = () => router.get(route('admin.finance.orders'), { status: status.value || undefined, search: search.value || undefined }, { preserveState: true, replace: true });
</script>
<template>
<Head title="Commerce orders" /><AdminLayout>
<PageHeader title="Commerce orders" subtitle="All cart/checkout orders with payment status." />
<div class="mb-4 flex flex-wrap gap-2">
<AppInput v-model="search" placeholder="Search order number" />
<AppSelect v-model="status" :options="[{value:'',label:'All statuses'},{value:'pending_payment',label:'Pending payment'},{value:'payment_submitted',label:'Proof submitted'},{value:'paid',label:'Paid'},{value:'refunded',label:'Refunded'},{value:'partially_refunded',label:'Partially refunded'},{value:'cancelled',label:'Cancelled'}]" />
<AppButton variant="outline" @click="apply">Filter</AppButton></div>
<AppCard class="!p-0 overflow-hidden"><ul class="divide-y divide-line">
<li v-for="o in orders.data" :key="o.id" class="flex flex-wrap justify-between gap-3 px-4 py-3">
<div class="min-w-0"><Link :href="route('admin.finance.orders.show', o.id)" class="font-medium text-heading hover:text-primary">{{ o.order_number }}</Link>
<p class="truncate text-[13px]">{{ o.buyer }} · {{ o.items }} · {{ o.created_at }}</p></div>
<div class="flex items-center gap-3"><strong class="text-heading">{{ fmt(o.total) }}</strong>
<AppBadge class="capitalize">{{ o.status.replace('_',' ') }}</AppBadge></div></li>
<li v-if="!orders.data.length" class="px-4 py-6 text-sm">No orders.</li></ul></AppCard>
<AppPagination :links="orders.links" class="mt-5" />
</AdminLayout></template>
