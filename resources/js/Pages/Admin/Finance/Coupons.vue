<script setup>
import { inject } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
defineProps({ coupons: Array });
const route = inject('route');
const form = useForm({ code: '', type: 'percent', value: '', min_amount: '', max_discount: '',
  expires_at: '', usage_limit: '', per_user_limit: '', applies_to: 'all' });
const submit = () => form.post(route('admin.finance.coupons.store'), { preserveScroll: true, onSuccess: () => form.reset() });
</script>
<template>
<Head title="Coupons" /><AdminLayout>
<PageHeader title="Coupons" subtitle="Discount codes with usage limits and product scope." />
<div class="grid gap-4 lg:grid-cols-3">
<AppCard class="h-fit"><h2 class="mb-3 font-bold text-heading">New coupon</h2>
<form class="space-y-3" @submit.prevent="submit">
<AppInput v-model="form.code" label="Code" required placeholder="WELCOME10" />
<AppSelect v-model="form.type" label="Type" :options="[{value:'percent',label:'Percent %'},{value:'fixed',label:'Fixed NPR'}]" />
<AppInput v-model="form.value" type="number" step="0.01" label="Value" required />
<AppInput v-model="form.min_amount" type="number" step="0.01" label="Minimum cart amount (optional)" />
<AppInput v-model="form.max_discount" type="number" step="0.01" label="Max discount (optional)" />
<AppInput v-model="form.expires_at" type="date" label="Expires (optional)" />
<AppInput v-model="form.usage_limit" type="number" label="Total usage limit (optional)" />
<AppInput v-model="form.per_user_limit" type="number" label="Per-user limit (optional)" />
<AppSelect v-model="form.applies_to" label="Applies to" :options="[{value:'all',label:'All products'},{value:'course',label:'Courses'},{value:'test',label:'Tests'},{value:'package',label:'Packages'},{value:'subscription',label:'Subscriptions'}]" />
<AppButton type="submit" class="w-full" :loading="form.processing">Create coupon</AppButton></form></AppCard>
<AppCard class="lg:col-span-2 !p-0 overflow-hidden"><ul class="divide-y divide-line">
<li v-for="c in coupons" :key="c.id" class="flex flex-wrap justify-between gap-3 px-4 py-3">
<div><strong class="text-heading">{{ c.code }}</strong>
<p class="text-[13px]">{{ c.type === 'percent' ? c.value + '%' : 'NPR ' + c.value }} · {{ c.applies_to }}
· used {{ c.redemptions_count }}<span v-if="c.usage_limit">/{{ c.usage_limit }}</span>
<span v-if="c.expires_at"> · expires {{ c.expires_at }}</span></p></div>
<div class="flex items-center gap-2"><AppBadge>{{ c.is_active ? 'Active' : 'Inactive' }}</AppBadge>
<AppButton size="sm" variant="outline" @click="router.patch(route('admin.finance.coupons.toggle', c.id))">{{ c.is_active ? 'Deactivate' : 'Activate' }}</AppButton></div></li>
<li v-if="!coupons.length" class="px-4 py-6 text-sm">No coupons yet.</li></ul></AppCard>
</div></AdminLayout></template>
