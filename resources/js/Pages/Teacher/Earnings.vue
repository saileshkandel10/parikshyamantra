<script setup>
import { inject, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppSelect from '@/Components/AppSelect.vue';
import StatCard from '@/Components/StatCard.vue';
const props = defineProps({ balances: Object, transactions: Object, byCourse: Array, sales: { type: Array, default: () => [] }, payoutMinimum: Number, refundWindowDays: Number, filters: Object });
const route = inject('route');
const type = ref(props.filters.type ?? '');
const fmt = (n) => 'NPR ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
function apply() { router.get(route('teacher.earnings.index'), { type: type.value || undefined }, { preserveState: true, replace: true }); }
</script>
<template>
    <Head title="Earnings" />
    <TeacherLayout>
        <PageHeader title="Earnings" :subtitle="`Your ledger only. Earnings become available after the ${refundWindowDays}-day refund window.`">
            <template #actions><AppButton :href="route('teacher.payouts.index')">Payouts</AppButton></template>
        </PageHeader>
        <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard label="Available balance" :value="fmt(balances.available)" note="Ready to request as payout" />
            <StatCard label="Pending" :value="fmt(balances.pending)" note="Inside refund window" />
            <StatCard label="Paid out" :value="fmt(balances.paid_out)" />
            <StatCard label="Lifetime earnings" :value="fmt(balances.lifetime_earnings)" />
        </div>
        <div class="grid gap-5 lg:grid-cols-[1fr_320px]">
            <section>
                <form class="mb-4 flex items-end gap-2" @submit.prevent="apply">
                    <div class="flex-1"><AppSelect v-model="type" label="Transaction type"
                        :options="[{value:'',label:'All types'},{value:'teacher_earning',label:'Teacher earning'},{value:'assistant_compensation',label:'Assistant compensation'},{value:'payout',label:'Payout'},{value:'refund',label:'Refund'}]" /></div>
                    <AppButton type="submit" variant="outline">Filter</AppButton>
                </form>
                <AppEmptyState v-if="!transactions.data.length" title="No transactions yet"
                    description="Earnings appear here when a paid course order is verified." />
                <AppCard v-else class="!p-0 overflow-hidden">
                    <ul class="divide-y divide-line">
                        <li v-for="t in transactions.data" :key="t.id" class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                            <div class="min-w-0">
                                <p class="truncate font-medium capitalize text-heading">{{ t.type.replaceAll('_',' ') }}
                                    <span v-if="t.course" class="font-normal">· {{ t.course.title_en }}</span></p>
                                <p class="text-[13px]">{{ t.reference }}</p>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="font-semibold" :class="t.amount < 0 ? 'text-red-600' : 'text-heading'">{{ fmt(t.amount) }}</span>
                                <AppBadge class="capitalize">{{ t.status }}</AppBadge>
                            </div>
                        </li>
                    </ul>
                </AppCard>
                <AppPagination :links="transactions.links" class="mt-5" />
            </section>
            <aside>
                <h2 class="mb-3 text-xl">By course (your share)</h2>
                <AppEmptyState v-if="!byCourse.length" title="No course earnings yet" />
                <AppCard v-else class="!p-0 overflow-hidden">
                    <ul class="divide-y divide-line">
                        <li v-for="(row, i) in byCourse" :key="i" class="flex items-center justify-between gap-3 px-4 py-3">
                            <span class="min-w-0 truncate font-medium text-heading">{{ row.course?.title_en ?? 'Course' }}
                                <span class="block text-[13px] font-normal">{{ row.sales }} sale(s)</span></span>
                            <span class="font-semibold text-heading">{{ fmt(row.total) }}</span>
                        </li>
                    </ul>
                </AppCard>
            </aside>
        </div>
        <section class="mt-8">
            <h2 class="mb-3 text-xl">Your recent sales</h2>
            <AppEmptyState v-if="!sales.length" title="No sales yet" description="Paid orders containing your courses, tests or packages appear here." />
            <AppCard v-else class="!p-0 overflow-hidden"><ul class="divide-y divide-line">
                <li v-for="sale in sales" :key="sale.id" class="flex items-center justify-between gap-3 px-4 py-3">
                    <span class="min-w-0 truncate font-medium text-heading">{{ sale.title }}
                        <span class="block text-[13px] font-normal capitalize">{{ sale.type.replace('_',' ') }} · {{ sale.order_number }}<span v-if="sale.refunded"> · refunded</span></span></span>
                    <span class="font-semibold text-heading">{{ fmt(sale.total) }}</span>
                </li></ul></AppCard>
        </section>
    </TeacherLayout>
</template>
