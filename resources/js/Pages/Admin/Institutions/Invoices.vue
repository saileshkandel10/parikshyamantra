<script setup>
import { inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';

const props = defineProps({
    invoices: { type: Object, required: true },
    organizations: { type: Array, default: () => [] },
    plans: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
});
const route = inject('route');
const status = ref(props.filters.status ?? '');

const form = useForm({
    organization_id: '', subscription_plan_id: '', description: '',
    amount: '', tax_percent: 0, due_at: '', notes: '',
});
function createInvoice() {
    form.post(route('admin.institution-invoices.store'),
        { preserveScroll: true, onSuccess: () => form.reset() });
}
function markPaid(invoice) {
    const reference = prompt(`Confirm manual payment for ${invoice.invoice_number}. Payment reference (optional):`);
    if (reference === null) return;
    router.post(route('admin.institution-invoices.mark-paid', invoice.id),
        { payment_method: 'manual', payment_reference: reference || null }, { preserveScroll: true });
}
function cancel(invoice) {
    if (confirm(`Cancel invoice ${invoice.invoice_number}?`)) {
        router.post(route('admin.institution-invoices.cancel', invoice.id), {}, { preserveScroll: true });
    }
}
function applyFilter() {
    router.get(route('admin.institution-invoices.index'),
        { status: status.value || undefined }, { preserveState: true, replace: true });
}
const fmtDate = (v) => (v ? new Date(v).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const money = (v) => `NPR ${Number(v).toLocaleString('en-IN', { minimumFractionDigits: 2 })}`;
const variant = (s) => ({ paid: 'success', issued: 'primary', overdue: 'accent', draft: 'neutral', cancelled: 'neutral' }[s] ?? 'neutral');
</script>

<template>
    <Head title="Institution invoices" />
    <AdminLayout>
        <PageHeader title="Institution invoices" subtitle="Marking an invoice paid activates the linked subscription plan immediately." />

        <AppCard class="mb-6">
            <template #header><h3>Issue invoice</h3></template>
            <form class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="createInvoice">
                <AppSelect v-model="form.organization_id" label="Institution" required :error="form.errors.organization_id"
                    :options="[{ value: '', label: 'Select institution' }, ...organizations.map((o) => ({ value: o.id, label: o.name }))]" />
                <AppSelect v-model="form.subscription_plan_id" label="Plan (activates on payment)"
                    :options="[{ value: '', label: 'No plan' }, ...plans.map((p) => ({ value: p.id, label: `${p.name_en} — NPR ${p.price}` }))]" />
                <AppInput v-model="form.description" label="Description" required :error="form.errors.description" />
                <AppInput v-model="form.amount" label="Amount (NPR)" type="number" required :error="form.errors.amount" />
                <AppInput v-model="form.tax_percent" label="Tax %" type="number" :error="form.errors.tax_percent" />
                <AppInput v-model="form.due_at" label="Due date" type="date" :error="form.errors.due_at" />
                <div class="flex items-end"><AppButton type="submit" :loading="form.processing">Issue invoice</AppButton></div>
            </form>
        </AppCard>

        <AppCard :padded="false">
            <template #header>
                <div class="flex flex-wrap items-end gap-3">
                    <h3 class="mr-auto">Invoices</h3>
                    <AppSelect v-model="status" label="Status"
                        :options="[{ value: '', label: 'All' }, { value: 'issued', label: 'Issued' }, { value: 'paid', label: 'Paid' }, { value: 'cancelled', label: 'Cancelled' }]"
                        @change="applyFilter" />
                </div>
            </template>
            <div v-if="invoices.data.length" class="overflow-x-auto">
                <table class="w-full min-w-[820px] text-left text-sm">
                    <thead><tr class="border-b border-line text-body">
                        <th class="px-5 py-3 font-semibold">Invoice</th>
                        <th class="px-5 py-3 font-semibold">Institution</th>
                        <th class="px-5 py-3 font-semibold">Plan</th>
                        <th class="px-5 py-3 font-semibold">Total</th>
                        <th class="px-5 py-3 font-semibold">Due</th>
                        <th class="px-5 py-3 font-semibold">Status</th>
                        <th class="px-5 py-3 font-semibold">Actions</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="invoice in invoices.data" :key="invoice.id" class="border-b border-line last:border-0">
                            <td class="px-5 py-3 font-semibold text-heading">{{ invoice.invoice_number }}</td>
                            <td class="px-5 py-3">{{ invoice.organization?.name }}</td>
                            <td class="px-5 py-3">{{ invoice.plan?.name_en ?? '—' }}</td>
                            <td class="px-5 py-3">{{ money(invoice.total) }}</td>
                            <td class="px-5 py-3">{{ fmtDate(invoice.due_at) }}</td>
                            <td class="px-5 py-3"><AppBadge :variant="variant(invoice.display_status)" class="capitalize">{{ invoice.display_status }}</AppBadge></td>
                            <td class="px-5 py-3">
                                <div v-if="!['paid', 'cancelled'].includes(invoice.status)" class="flex gap-2">
                                    <AppButton size="sm" @click="markPaid(invoice)">Mark paid</AppButton>
                                    <AppButton size="sm" variant="ghost" @click="cancel(invoice)">Cancel</AppButton>
                                </div>
                                <span v-else class="text-body">{{ invoice.paid_at ? `Paid ${fmtDate(invoice.paid_at)}` : '—' }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="p-5"><AppEmptyState title="No invoices yet" description="Upgrade requests and manually issued invoices appear here." /></div>
        </AppCard>
        <AppPagination :links="invoices.links" class="mt-4" />
    </AdminLayout>
</template>
