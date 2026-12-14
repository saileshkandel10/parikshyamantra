<script setup>
import { inject, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppInput from '@/Components/AppInput.vue';
const props = defineProps({ lines: Array, subtotal: Number, discount: Number, tax: Number,
    taxPercent: Number, total: Number, currency: String, couponCode: String,
    checkoutInfo: Object, idempotencyKey: String });
const route = inject('route');
const fmt = (n) => props.currency + ' ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
const coupon = useForm({ code: '' });
const method = ref('manual');
const checkoutForm = useForm({ idempotency_key: props.idempotencyKey, method: 'manual' });
const checkout = () => { checkoutForm.method = method.value; checkoutForm.post(route('student.checkout')); };
</script>
<template>
    <Head title="Cart & checkout" />
    <StudentLayout>
        <PageHeader title="Cart & checkout" subtitle="Review items, apply a coupon, then place the order. Manual payment: transfer and upload proof on the order page." />
        <AppEmptyState v-if="!lines.length" title="Your cart is empty"
            description="Browse packages, paid courses and paid tests to add items." />
        <div v-else class="grid gap-4 lg:grid-cols-3">
            <AppCard class="lg:col-span-2 !p-0 overflow-hidden">
                <ul class="divide-y divide-line">
                    <li v-for="l in lines" :key="l.cart_item_id" class="flex items-center justify-between gap-3 px-4 py-3">
                        <div><p class="font-medium text-heading">{{ l.title }}</p>
                            <p class="text-[13px] capitalize">{{ l.type.replace('_', ' ') }}
                                <span v-if="l.discount"> · discount −{{ fmt(l.discount) }}</span></p></div>
                        <div class="flex items-center gap-3">
                            <span class="font-semibold text-heading">{{ fmt(l.total) }}</span>
                            <button class="text-sm font-semibold text-red-600"
                                @click="router.delete(route('student.cart.remove', l.cart_item_id))">Remove</button>
                        </div>
                    </li>
                </ul>
                <div class="border-t border-line px-4 py-3">
                    <form v-if="!couponCode" class="flex gap-2" @submit.prevent="coupon.post(route('student.cart.coupon'))">
                        <AppInput v-model="coupon.code" placeholder="Coupon code" class="flex-1" />
                        <AppButton type="submit" variant="outline">Apply</AppButton>
                    </form>
                    <p v-else class="text-sm">Coupon <strong>{{ couponCode }}</strong> applied.
                        <button class="font-semibold text-red-600" @click="router.delete(route('student.cart.coupon.remove'))">Remove</button></p>
                </div>
            </AppCard>
            <AppCard class="h-fit">
                <h2 class="mb-3 font-bold text-heading">Order summary</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt>Subtotal</dt><dd>{{ fmt(subtotal) }}</dd></div>
                    <div v-if="discount" class="flex justify-between"><dt>Discount</dt><dd>−{{ fmt(discount) }}</dd></div>
                    <div v-if="tax" class="flex justify-between"><dt>Tax ({{ taxPercent }}%)</dt><dd>{{ fmt(tax) }}</dd></div>
                    <div class="flex justify-between border-t border-line pt-2 text-base font-bold text-heading">
                        <dt>Total</dt><dd>{{ fmt(total) }}</dd></div>
                </dl>
                <fieldset class="mt-4 space-y-2 text-sm">
                    <legend class="mb-1 font-semibold text-heading">Payment method</legend>
                    <label class="flex gap-2"><input v-model="method" type="radio" value="manual" />
                        Manual transfer + proof upload (bank / eSewa / Khalti)</label>
                    <label v-if="checkoutInfo.gateways.esewa" class="flex gap-2">
                        <input v-model="method" type="radio" value="esewa" /> eSewa online</label>
                    <label v-if="checkoutInfo.gateways.khalti" class="flex gap-2">
                        <input v-model="method" type="radio" value="khalti" /> Khalti online</label>
                    <label v-if="checkoutInfo.gateways.fonepay" class="flex gap-2">
                        <input v-model="method" type="radio" value="fonepay" /> Fonepay QR</label>
                    <p v-if="!checkoutInfo.gateways.esewa && !checkoutInfo.gateways.khalti && !checkoutInfo.gateways.fonepay"
                        class="text-[13px]">Online gateways are not enabled yet — manual verification is active.</p>
                </fieldset>
                <AppButton class="mt-4 w-full" :loading="checkoutForm.processing" @click="checkout">
                    Place order</AppButton>
                <button class="mt-3 w-full text-sm font-semibold text-red-600"
                    @click="router.post(route('student.cart.clear'))">Clear cart</button>
            </AppCard>
        </div>
    </StudentLayout>
</template>
