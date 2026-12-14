<script setup>
import { inject } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import InstitutionLayout from '@/Layouts/InstitutionLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';

defineProps({
    organization: { type: Object, required: true },
    invoices: { type: Array, default: () => [] },
});
const route = inject('route');
const fmtDate = (v) => (v ? new Date(v).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const money = (v, currency = 'NPR') => `${currency} ${Number(v).toLocaleString('en-IN', { minimumFractionDigits: 2 })}`;
const variant = (status) => ({ paid: 'success', issued: 'primary', overdue: 'accent', draft: 'neutral', cancelled: 'neutral' }[status] ?? 'neutral');
</script>

<template>
    <Head :title="`${organization.name} invoices`" />
    <InstitutionLayout>
        <PageHeader title="Invoices" subtitle="Subscription invoices for this institution. Payment is confirmed manually by the platform admin." />

        <AppCard :padded="false">
            <div v-if="invoices.length" class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead><tr class="border-b border-line text-body">
                        <th class="px-5 py-3 font-semibold">Invoice</th>
                        <th class="px-5 py-3 font-semibold">Plan</th>
                        <th class="px-5 py-3 font-semibold">Total</th>
                        <th class="px-5 py-3 font-semibold">Issued</th>
                        <th class="px-5 py-3 font-semibold">Due</th>
                        <th class="px-5 py-3 font-semibold">Status</th>
                        <th class="px-5 py-3 font-semibold">Actions</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="invoice in invoices" :key="invoice.id" class="border-b border-line last:border-0">
                            <td class="px-5 py-3 font-semibold text-heading">{{ invoice.invoice_number }}</td>
                            <td class="px-5 py-3">{{ invoice.plan?.name_en ?? '—' }}</td>
                            <td class="px-5 py-3">{{ money(invoice.total, invoice.currency) }}</td>
                            <td class="px-5 py-3">{{ fmtDate(invoice.issued_at) }}</td>
                            <td class="px-5 py-3">{{ fmtDate(invoice.due_at) }}</td>
                            <td class="px-5 py-3">
                                <AppBadge :variant="variant(invoice.display_status)" class="capitalize">{{ invoice.display_status }}</AppBadge>
                            </td>
                            <td class="px-5 py-3">
                                <Link :href="route('institution.org.invoices.print', [organization.slug, invoice.id])"
                                    class="font-semibold text-primary">View / print</Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="p-5">
                <AppEmptyState title="No invoices yet" description="Invoices appear here when you upgrade your subscription." />
            </div>
        </AppCard>
    </InstitutionLayout>
</template>
