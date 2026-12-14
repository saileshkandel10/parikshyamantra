<script setup>
import { inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import StatCard from '@/Components/StatCard.vue';
const props = defineProps({ transactions: Object, orders: Array, courses: Array,
    paidTotal: Number, platformCommissionTotal: Number, canManage: Boolean, filters: Object });
const route = inject('route');
const type = ref(props.filters.type ?? '');
const fmt = (n) => 'NPR ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
const form = useForm({ email: '', course_id: props.courses[0]?.id ?? '', amount: '',
    payment_method: 'bank', mark_paid: true });
function apply() {
    router.get(route('admin.finance.index'), { type: type.value || undefined },
        { preserveState: true, replace: true });
}
function createOrder() {
    form.post(route('admin.finance.manual-orders.store'),
        { preserveScroll: true, onSuccess: () => form.reset() });
}
function orderAction(order, action) {
    if (action === 'refund' && !confirm(`Refund order #${order.id}? Earnings will be reversed and enrollment cancelled.`)) return;
    router.post(route(`admin.finance.orders.${action}`, order.id), {}, { preserveScroll: true });
}
</script>
<template>
    <Head title="Finance" />
    <AdminLayout>
        <PageHeader title="Finance"
            subtitle="Immutable ledger. Manual proof verification is primary; gateways enable with merchant credentials." />
        <div class="mb-6 grid gap-4 sm:grid-cols-2">
            <StatCard label="Paid orders total" :value="fmt(paidTotal)" />
            <StatCard label="Platform commission (net of refunds)" :value="fmt(platformCommissionTotal)" />
        </div>
        <div class="grid gap-5 lg:grid-cols-[380px_1fr]">
            <div class="space-y-5">
                <AppCard v-if="canManage" class="h-fit">
                    <h2 class="mb-4 text-lg">Manual course order</h2>
                    <form class="space-y-4" @submit.prevent="createOrder">
                        <AppInput v-model="form.email" type="email" label="Student email" required :error="form.errors.email" />
                        <AppSelect v-model="form.course_id" label="Course" required
                            :options="courses.map(c => ({ value: c.id, label: `${c.title_en} (NPR ${c.price})` }))"
                            :error="form.errors.course_id" />
                        <AppInput v-model="form.amount" type="number" step="any" label="Amount (blank = course price)" :error="form.errors.amount" />
                        <AppSelect v-model="form.payment_method" label="Payment method"
                            :options="[{value:'bank',label:'Bank transfer'},{value:'esewa',label:'eSewa'},{value:'khalti',label:'Khalti'},{value:'cash',label:'Cash'},{value:'manual',label:'Manual'}]" />
                        <label class="flex items-center gap-2 text-sm font-medium text-heading">
                            <input v-model="form.mark_paid" type="checkbox" class="h-5 w-5" />
                            Mark paid now (generates earnings + enrollment)</label>
                        <AppButton type="submit" :loading="form.processing">Create order</AppButton>
                    </form>
                </AppCard>
                <AppCard class="!p-0 overflow-hidden">
                    <h2 class="border-b border-line px-4 py-3 text-base">Recent orders</h2>
                    <AppEmptyState v-if="!orders.length" title="No orders yet" />
                    <ul v-else class="divide-y divide-line">
                        <li v-for="o in orders" :key="o.id" class="px-4 py-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="font-medium text-heading">{{ o.order_number }} · {{ o.item_title }}</p>
                                <AppBadge class="capitalize">{{ o.status }}</AppBadge>
                            </div>
                            <p class="text-sm">{{ o.user?.name }} · {{ fmt(o.amount) }} · {{ o.payment_method ?? '—' }}</p>
                            <div v-if="canManage" class="mt-2 flex gap-2">
                                <AppButton v-if="o.status === 'pending'" size="sm" @click="orderAction(o, 'mark-paid')">Mark paid</AppButton>
                                <AppButton v-if="o.status === 'paid'" size="sm" variant="outline" @click="orderAction(o, 'refund')">Refund</AppButton>
                            </div>
                        </li>
                    </ul>
                </AppCard>
            </div>
            <section>
                <form class="mb-4 flex items-end gap-2" @submit.prevent="apply">
                    <div class="flex-1"><AppSelect v-model="type" label="Transaction type"
                        :options="[{value:'',label:'All types'},{value:'sale',label:'Sale'},{value:'platform_commission',label:'Platform commission'},{value:'teacher_earning',label:'Teacher earning'},{value:'assistant_compensation',label:'Assistant compensation'},{value:'payout',label:'Payout'},{value:'refund',label:'Refund'}]" /></div>
                    <AppButton type="submit" variant="outline">Filter</AppButton>
                </form>
                <AppEmptyState v-if="!transactions.data.length" title="No transactions yet" />
                <AppCard v-else class="!p-0 overflow-hidden">
                    <ul class="divide-y divide-line">
                        <li v-for="t in transactions.data" :key="t.id" class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                            <div class="min-w-0">
                                <p class="truncate font-medium capitalize text-heading">{{ t.type.replaceAll('_',' ') }}
                                    <span class="font-normal">· {{ t.beneficiary?.name ?? 'Platform' }}</span>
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
        </div>
    </AdminLayout>
</template>
