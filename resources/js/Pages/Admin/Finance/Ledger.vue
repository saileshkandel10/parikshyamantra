<script setup>
import { inject, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppInput from '@/Components/AppInput.vue';
import AppButton from '@/Components/AppButton.vue';
const props = defineProps({ rows: Object, filters: Object });
const route = inject('route');
const type = ref(props.filters.type ?? ''); const from = ref(props.filters.from ?? ''); const to = ref(props.filters.to ?? '');
const fmt = (n) => 'NPR ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
const apply = () => router.get(route('admin.finance.ledger'), { type: type.value || undefined, from: from.value || undefined, to: to.value || undefined }, { preserveState: true, replace: true });
const exportUrl = () => route('admin.finance.ledger', { export: 1, type: type.value || undefined, from: from.value || undefined, to: to.value || undefined });
</script>
<template>
<Head title="Financial ledger" /><AdminLayout>
<PageHeader title="Financial ledger" subtitle="Immutable. Corrections are reversal rows, never edits." />
<div class="mb-4 flex flex-wrap gap-2">
<AppSelect v-model="type" :options="[{value:'',label:'All types'},{value:'sale',label:'Sale'},{value:'platform_commission',label:'Platform commission'},{value:'teacher_earning',label:'Teacher earning'},{value:'assistant_compensation',label:'Assistant compensation'},{value:'payout',label:'Payout'},{value:'refund',label:'Refund'}]" />
<AppInput v-model="from" type="date" /><AppInput v-model="to" type="date" />
<AppButton variant="outline" @click="apply">Filter</AppButton>
<a class="inline-flex min-h-[44px] items-center rounded-xl border border-line bg-white px-5 font-semibold text-heading" :href="exportUrl()">Export CSV</a></div>
<AppCard class="!p-0 overflow-x-auto"><table class="w-full min-w-[720px] text-sm">
<thead><tr class="border-b border-line text-left"><th class="px-4 py-2">Type</th><th class="px-4 py-2">Beneficiary</th><th class="px-4 py-2 text-right">Amount</th><th class="px-4 py-2">Reference</th><th class="px-4 py-2">Date</th></tr></thead>
<tbody><tr v-for="t in rows.data" :key="t.id" class="border-b border-line">
<td class="px-4 py-2 capitalize">{{ t.type.replaceAll('_',' ') }}</td>
<td class="px-4 py-2">{{ t.beneficiary ?? 'Platform' }}</td>
<td class="px-4 py-2 text-right" :class="t.amount < 0 ? 'text-red-600' : ''">{{ fmt(t.amount) }}</td>
<td class="px-4 py-2">{{ t.reference }}</td><td class="px-4 py-2">{{ t.created_at }}</td></tr>
<tr v-if="!rows.data.length"><td colspan="5" class="px-4 py-6">No ledger rows.</td></tr></tbody></table></AppCard>
<AppPagination :links="rows.links" class="mt-5" />
</AdminLayout></template>
