<script setup>
import { inject } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import InstitutionLayout from '@/Layouts/InstitutionLayout.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';

defineProps({
    organization: { type: Object, required: true },
    invoice: { type: Object, required: true },
});
const route = inject('route');
const fmtDate = (v) => (v ? new Date(v).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const money = (v, currency = 'NPR') => `${currency} ${Number(v).toLocaleString('en-IN', { minimumFractionDigits: 2 })}`;
function print() { window.print(); }
</script>

<template>
    <Head :title="`Invoice ${invoice.invoice_number}`" />
    <InstitutionLayout>
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden">
            <Link :href="route('institution.org.invoices', organization.slug)" class="text-sm font-semibold text-primary">Back to invoices</Link>
            <AppButton @click="print">Print invoice</AppButton>
        </div>

        <div class="mx-auto max-w-3xl rounded-2xl border border-line bg-white p-6 sm:p-10">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-line pb-6">
                <div>
                    <p class="text-[22px] font-bold text-heading">ParikshyaMantra</p>
                    <p class="text-sm text-body">Online examination & LMS platform for Nepal</p>
                </div>
                <div class="text-right">
                    <p class="text-lg font-bold text-heading">Invoice {{ invoice.invoice_number }}</p>
                    <AppBadge class="mt-1 capitalize">{{ invoice.display_status }}</AppBadge>
                </div>
            </div>

            <div class="grid gap-6 py-6 sm:grid-cols-2">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wide text-body">Billed to</p>
                    <p class="mt-1 font-semibold text-heading">{{ organization.name }}</p>
                    <p v-if="organization.address" class="text-sm text-body">{{ organization.address }}</p>
                    <p v-if="organization.district" class="text-sm text-body">{{ organization.district }}<span v-if="organization.province">, {{ organization.province }}</span></p>
                    <p v-if="organization.pan_vat" class="text-sm text-body">PAN/VAT: {{ organization.pan_vat }}</p>
                </div>
                <div class="sm:text-right">
                    <p class="text-sm text-body">Issued: <span class="font-semibold text-heading">{{ fmtDate(invoice.issued_at) }}</span></p>
                    <p class="text-sm text-body">Due: <span class="font-semibold text-heading">{{ fmtDate(invoice.due_at) }}</span></p>
                    <p v-if="invoice.paid_at" class="text-sm text-body">Paid: <span class="font-semibold text-heading">{{ fmtDate(invoice.paid_at) }}</span></p>
                    <p v-if="invoice.payment_method" class="text-sm text-body">Method: {{ invoice.payment_method }}<span v-if="invoice.payment_reference"> · {{ invoice.payment_reference }}</span></p>
                </div>
            </div>

            <table class="w-full text-left text-sm">
                <thead><tr class="border-b border-line text-body">
                    <th class="py-2 font-semibold">Description</th>
                    <th class="py-2 text-right font-semibold">Amount</th>
                </tr></thead>
                <tbody>
                    <tr v-for="(item, i) in invoice.items ?? []" :key="i" class="border-b border-line">
                        <td class="py-3">{{ item.description }}</td>
                        <td class="py-3 text-right">{{ money(item.amount, invoice.currency) }}</td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr><td class="py-2 text-right text-body">Subtotal</td><td class="py-2 text-right">{{ money(invoice.subtotal, invoice.currency) }}</td></tr>
                    <tr v-if="Number(invoice.tax_amount) > 0">
                        <td class="py-2 text-right text-body">Tax ({{ invoice.tax_percent }}%)</td>
                        <td class="py-2 text-right">{{ money(invoice.tax_amount, invoice.currency) }}</td>
                    </tr>
                    <tr class="border-t border-line">
                        <td class="py-3 text-right font-bold text-heading">Total</td>
                        <td class="py-3 text-right font-bold text-heading">{{ money(invoice.total, invoice.currency) }}</td>
                    </tr>
                </tfoot>
            </table>

            <p v-if="invoice.notes" class="mt-6 rounded-xl bg-surface p-4 text-sm text-body">{{ invoice.notes }}</p>
            <p class="mt-6 text-sm text-body">
                Payment is confirmed manually by the platform admin. Your subscription activates after confirmation.
            </p>
        </div>
    </InstitutionLayout>
</template>
