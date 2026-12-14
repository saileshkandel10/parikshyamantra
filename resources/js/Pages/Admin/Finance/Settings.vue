<script setup>
import { inject } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppInput from '@/Components/AppInput.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
const props = defineProps({ settings: Object, gatewayStatus: Object });
const route = inject('route');
const form = useForm({ ...props.settings,
  gateway_esewa_enabled: props.settings.gateway_esewa_enabled === '1',
  gateway_khalti_enabled: props.settings.gateway_khalti_enabled === '1',
  gateway_fonepay_enabled: props.settings.gateway_fonepay_enabled === '1' });
const submit = () => form.patch(route('admin.finance.settings.update'), { preserveScroll: true });
</script>
<template>
<Head title="Finance settings" /><AdminLayout>
<PageHeader title="Finance settings" subtitle="Central admin only. Bank details shown at checkout for manual transfer + proof verification." />
<form class="grid gap-4 lg:grid-cols-2" @submit.prevent="submit">
<AppCard class="space-y-3"><h2 class="font-bold text-heading">Manual payment accounts</h2>
<AppInput v-model="form.bank_name" label="Bank name" />
<AppInput v-model="form.account_name" label="Account name" />
<AppInput v-model="form.account_number" label="Account number" />
<AppInput v-model="form.branch" label="Branch" />
<AppInput v-model="form.esewa_id" label="eSewa ID (manual transfer)" />
<AppInput v-model="form.khalti_id" label="Khalti ID (manual transfer)" />
<AppInput v-model="form.tax_percent" type="number" step="0.01" label="Tax percent (0 = no tax)" />
<AppInput v-model="form.currency" label="Currency" /></AppCard>
<div class="space-y-4">
<AppCard class="space-y-3"><h2 class="font-bold text-heading">Checkout instructions</h2>
<AppTextarea v-model="form.instructions_en" label="English" />
<AppTextarea v-model="form.instructions_ne" label="Nepali" /></AppCard>
<AppCard class="space-y-3"><h2 class="font-bold text-heading">Online gateways</h2>
<p class="text-sm">A gateway works only when merchant credentials are set in the server environment
(ESEWA_*, KHALTI_*, FONEPAY_*) AND its toggle is on. Until then checkout uses manual verification only.</p>
<label v-for="g in ['esewa','khalti','fonepay']" :key="g" class="flex items-center gap-2 text-sm capitalize">
<input v-model="form['gateway_' + g + '_enabled']" type="checkbox" /> {{ g }}
<AppBadge>{{ gatewayStatus[g].configured ? 'credentials configured' : 'no merchant credentials' }}</AppBadge>
<AppBadge v-if="gatewayStatus[g].enabled">live</AppBadge></label></AppCard>
<AppButton type="submit" class="w-full" :loading="form.processing">Save finance settings</AppButton>
</div></form></AdminLayout></template>
