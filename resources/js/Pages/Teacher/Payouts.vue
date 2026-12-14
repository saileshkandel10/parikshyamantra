<script setup>
import { inject } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import StatCard from '@/Components/StatCard.vue';
const props = defineProps({ payouts: Object, balances: Object, payoutMinimum: Number });
const route = inject('route');
const form = useForm({ amount: '', method: 'bank', account_name: '', account_number: '' });
const fmt = (n) => 'NPR ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
function submit() { form.post(route('teacher.payouts.store'), { preserveScroll: true, onSuccess: () => form.reset() }); }
</script>
<template>
    <Head title="Payouts" />
    <TeacherLayout>
        <PageHeader title="Payouts" :subtitle="`Minimum request ${fmt(payoutMinimum)}. Account details are encrypted and shown masked.`" />
        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <StatCard label="Available" :value="fmt(balances.available)" />
            <StatCard label="Reserved (pending requests)" :value="fmt(balances.reserved)" />
            <StatCard label="Paid out" :value="fmt(balances.paid_out)" />
        </div>
        <div class="grid gap-5 lg:grid-cols-[380px_1fr]">
            <AppCard class="h-fit">
                <h2 class="mb-4 text-lg">Request payout</h2>
                <form class="space-y-4" @submit.prevent="submit">
                    <AppInput v-model="form.amount" type="number" step="any" label="Amount (NPR)" required :error="form.errors.amount" />
                    <AppSelect v-model="form.method" label="Method"
                        :options="[{value:'bank',label:'Bank transfer'},{value:'esewa',label:'eSewa'},{value:'khalti',label:'Khalti'}]" />
                    <AppInput v-model="form.account_name" label="Account name" required :error="form.errors.account_name" />
                    <AppInput v-model="form.account_number" label="Account / wallet number" required :error="form.errors.account_number" />
                    <AppButton type="submit" :loading="form.processing" :disabled="balances.available < payoutMinimum">
                        Request payout</AppButton>
                    <p v-if="balances.available < payoutMinimum" class="text-sm">
                        Available balance is below the minimum payout.</p>
                </form>
            </AppCard>
            <section>
                <AppEmptyState v-if="!payouts.data.length" title="No payout requests yet" />
                <AppCard v-else class="!p-0 overflow-hidden">
                    <ul class="divide-y divide-line">
                        <li v-for="p in payouts.data" :key="p.id" class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                            <div>
                                <p class="font-medium text-heading">{{ fmt(p.amount) }} · <span class="capitalize">{{ p.method }}</span></p>
                                <p class="text-[13px]">{{ p.account_name }} · {{ p.account_masked }}
                                    <span v-if="p.notes"> · {{ p.notes }}</span></p>
                            </div>
                            <AppBadge class="capitalize">{{ p.status }}</AppBadge>
                        </li>
                    </ul>
                </AppCard>
                <AppPagination :links="payouts.links" class="mt-5" />
            </section>
        </div>
    </TeacherLayout>
</template>
