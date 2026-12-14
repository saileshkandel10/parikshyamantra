<script setup>
import { Head } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
const props = defineProps({ invoice: Object });
const fmt = (n) => props.invoice.currency + ' ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
</script>
<template>
    <Head :title="'Invoice ' + invoice.invoice_number" />
    <StudentLayout>
        <div class="mx-auto max-w-3xl">
            <div class="mb-4 flex items-center justify-between print:hidden">
                <h1 class="text-xl font-bold text-heading">Invoice</h1>
                <AppButton variant="outline" @click="window.print()">Print / save PDF</AppButton>
            </div>
            <AppCard>
                <div class="flex flex-wrap justify-between gap-3 border-b border-line pb-4">
                    <div><p class="text-lg font-bold text-heading">ParikshyaMantra</p>
                        <p class="text-sm">Invoice {{ invoice.invoice_number }}</p></div>
                    <div class="text-right text-sm">
                        <AppBadge class="capitalize">{{ invoice.status }}</AppBadge>
                        <p class="mt-2">Issued {{ invoice.issued_at }}</p>
                        <p v-if="invoice.paid_at">Paid {{ invoice.paid_at }}</p>
                    </div>
                </div>
                <p class="mt-4 text-sm">Billed to <strong>{{ invoice.organization || invoice.buyer }}</strong>
                    <span v-if="invoice.buyer_email"> · {{ invoice.buyer_email }}</span></p>
                <table class="mt-4 w-full text-sm">
                    <thead><tr class="border-b border-line text-left">
                        <th class="py-2">Item</th><th class="py-2 text-right">Price</th>
                        <th class="py-2 text-right">Discount</th><th class="py-2 text-right">Tax</th>
                        <th class="py-2 text-right">Total</th></tr></thead>
                    <tbody>
                        <tr v-for="(i, idx) in invoice.items" :key="idx" class="border-b border-line">
                            <td class="py-2">{{ i.title }}</td><td class="py-2 text-right">{{ fmt(i.price) }}</td>
                            <td class="py-2 text-right">{{ fmt(i.discount) }}</td>
                            <td class="py-2 text-right">{{ fmt(i.tax) }}</td>
                            <td class="py-2 text-right font-semibold">{{ fmt(i.total) }}</td></tr>
                    </tbody>
                </table>
                <dl class="ml-auto mt-4 w-64 space-y-1 text-sm">
                    <div class="flex justify-between"><dt>Subtotal</dt><dd>{{ fmt(invoice.subtotal) }}</dd></div>
                    <div v-if="invoice.discount" class="flex justify-between"><dt>Discount</dt><dd>−{{ fmt(invoice.discount) }}</dd></div>
                    <div v-if="invoice.tax" class="flex justify-between"><dt>Tax</dt><dd>{{ fmt(invoice.tax) }}</dd></div>
                    <div class="flex justify-between border-t border-line pt-2 font-bold text-heading">
                        <dt>Total</dt><dd>{{ fmt(invoice.total) }}</dd></div>
                </dl>
            </AppCard>
        </div>
    </StudentLayout>
</template>
