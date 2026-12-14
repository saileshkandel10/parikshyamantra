<script setup>
import { inject } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppInput from '@/Components/AppInput.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
const props = defineProps({ order: Object, checkoutInfo: Object, isOwner: Boolean });
const route = inject('route');
const fmt = (n) => props.order.currency + ' ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
const proof = useForm({ proof: null, amount_claimed: props.order.total, reference: '' });
const refund = useForm({ reason: '', order_item_id: null });
const submitProof = () => proof.post(route('student.orders.proof', props.order.id), { forceFormData: true });
const pay = (provider) => router.post(route('student.orders.pay', [props.order.id, provider]));
</script>
<template>
    <Head :title="'Order ' + order.order_number" />
    <StudentLayout>
        <PageHeader :title="'Order ' + order.order_number" :subtitle="'Placed ' + order.created_at" />
        <div class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <AppCard class="!p-0 overflow-hidden">
                    <ul class="divide-y divide-line">
                        <li v-for="i in order.items" :key="i.id" class="flex justify-between gap-3 px-4 py-3">
                            <div><p class="font-medium text-heading">{{ i.title }}</p>
                                <p class="text-[13px] capitalize">{{ i.type.replace('_', ' ') }} · {{ i.fulfillment_status }}</p></div>
                            <span class="font-semibold text-heading">{{ fmt(i.total) }}</span>
                        </li>
                    </ul>
                    <dl class="space-y-1 border-t border-line px-4 py-3 text-sm">
                        <div class="flex justify-between"><dt>Subtotal</dt><dd>{{ fmt(order.subtotal) }}</dd></div>
                        <div v-if="order.discount" class="flex justify-between"><dt>Discount</dt><dd>−{{ fmt(order.discount) }}</dd></div>
                        <div v-if="order.tax" class="flex justify-between"><dt>Tax</dt><dd>{{ fmt(order.tax) }}</dd></div>
                        <div class="flex justify-between font-bold text-heading"><dt>Total</dt><dd>{{ fmt(order.total) }}</dd></div>
                    </dl>
                </AppCard>
                <AppCard v-if="order.proofs.length">
                    <h2 class="mb-2 font-bold text-heading">Payment proofs</h2>
                    <ul class="space-y-2 text-sm">
                        <li v-for="p in order.proofs" :key="p.id" class="flex flex-wrap justify-between gap-2">
                            <span>{{ p.created_at }} · claimed {{ fmt(p.amount_claimed) }}
                                <span v-if="p.reference">· ref {{ p.reference }}</span>
                                <span v-if="p.notes" class="block text-red-600">{{ p.notes }}</span></span>
                            <AppBadge class="capitalize">{{ p.status }}</AppBadge>
                        </li>
                    </ul>
                </AppCard>
                <AppCard v-if="isOwner && order.status === 'paid'">
                    <h2 class="mb-2 font-bold text-heading">Request refund</h2>
                    <form class="space-y-3" @submit.prevent="refund.post(route('student.orders.refund-request', order.id))">
                        <AppTextarea v-model="refund.reason" required placeholder="Reason for refund" />
                        <AppButton type="submit" variant="outline">Request refund</AppButton>
                    </form>
                </AppCard>
            </div>
            <div class="space-y-4">
                <AppCard>
                    <p class="text-sm">Status</p>
                    <AppBadge class="mt-1 capitalize">{{ order.status.replace('_', ' ') }}</AppBadge>
                    <p v-if="order.paid_at" class="mt-2 text-sm">Paid {{ order.paid_at }}</p>
                    <Link v-if="order.invoice" :href="route('student.invoices.show', order.invoice.id)"
                        class="mt-3 block font-semibold text-primary">
                        Invoice {{ order.invoice.invoice_number }}</Link>
                </AppCard>
                <AppCard v-if="isOwner && ['pending_payment', 'payment_submitted'].includes(order.status)">
                    <h2 class="mb-2 font-bold text-heading">Pay {{ fmt(order.total) }}</h2>
                    <p class="text-sm">{{ checkoutInfo.instructions_en }}</p>
                    <dl class="mt-3 space-y-1 text-sm">
                        <div v-if="checkoutInfo.bank_name"><dt class="font-semibold">Bank</dt><dd>{{ checkoutInfo.bank_name }}<span v-if="checkoutInfo.branch">, {{ checkoutInfo.branch }}</span></dd></div>
                        <div v-if="checkoutInfo.account_name"><dt class="font-semibold">Account name</dt><dd>{{ checkoutInfo.account_name }}</dd></div>
                        <div v-if="checkoutInfo.account_number"><dt class="font-semibold">Account number</dt><dd>{{ checkoutInfo.account_number }}</dd></div>
                        <div v-if="checkoutInfo.esewa_id"><dt class="font-semibold">eSewa ID</dt><dd>{{ checkoutInfo.esewa_id }}</dd></div>
                        <div v-if="checkoutInfo.khalti_id"><dt class="font-semibold">Khalti ID</dt><dd>{{ checkoutInfo.khalti_id }}</dd></div>
                        <p v-if="!checkoutInfo.bank_name && !checkoutInfo.esewa_id && !checkoutInfo.khalti_id"
                            class="text-amber-700">Payment account details are not configured yet — please contact support before transferring.</p>
                    </dl>
                    <div class="mt-4 space-y-2">
                        <AppButton v-if="checkoutInfo.gateways.esewa" class="w-full" @click="pay('esewa')">Pay with eSewa</AppButton>
                        <AppButton v-if="checkoutInfo.gateways.khalti" class="w-full" @click="pay('khalti')">Pay with Khalti</AppButton>
                        <AppButton v-if="checkoutInfo.gateways.fonepay" class="w-full" @click="pay('fonepay')">Pay with Fonepay</AppButton>
                    </div>
                    <form class="mt-4 space-y-3 border-t border-line pt-4" @submit.prevent="submitProof">
                        <label class="block text-sm font-semibold text-heading">Upload payment proof
                            <input type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" class="mt-1 block w-full text-sm"
                                @input="proof.proof = $event.target.files[0]" required /></label>
                        <AppInput v-model="proof.amount_claimed" type="number" step="0.01" label="Amount transferred" required />
                        <AppInput v-model="proof.reference" label="Transaction reference (optional)" />
                        <p v-if="proof.errors.proof" class="text-sm text-red-600">{{ proof.errors.proof }}</p>
                        <AppButton type="submit" class="w-full" :loading="proof.processing">Submit proof for verification</AppButton>
                    </form>
                </AppCard>
            </div>
        </div>
    </StudentLayout>
</template>
