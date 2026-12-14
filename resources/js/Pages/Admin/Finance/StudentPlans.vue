<script setup>
import { inject } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppInput from '@/Components/AppInput.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
defineProps({ plans: Array });
const route = inject('route');
const fmt = (n) => 'NPR ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
const form = useForm({ name_en: '', name_ne: '', description_en: '', price: '', duration_days: 30,
  all_courses: false, all_tests: true, all_materials: false });
const submit = () => form.post(route('admin.finance.student-plans.store'), { preserveScroll: true, onSuccess: () => form.reset() });
</script>
<template>
<Head title="Student subscription plans" /><AdminLayout>
<PageHeader title="Student subscription plans" subtitle="All-access plans. Entitlements unlock paid content while active." />
<div class="grid gap-4 lg:grid-cols-3">
<AppCard class="h-fit"><h2 class="mb-3 font-bold text-heading">New plan</h2>
<form class="space-y-3" @submit.prevent="submit">
<AppInput v-model="form.name_en" label="Name (English)" required />
<AppInput v-model="form.name_ne" label="Name (Nepali)" required />
<AppTextarea v-model="form.description_en" label="Description" />
<AppInput v-model="form.price" type="number" step="0.01" label="Price NPR" required />
<AppInput v-model="form.duration_days" type="number" label="Duration days" required />
<label class="flex gap-2 text-sm"><input v-model="form.all_courses" type="checkbox" /> All paid courses</label>
<label class="flex gap-2 text-sm"><input v-model="form.all_tests" type="checkbox" /> All paid tests</label>
<label class="flex gap-2 text-sm"><input v-model="form.all_materials" type="checkbox" /> All paid materials</label>
<AppButton type="submit" class="w-full" :loading="form.processing">Create plan</AppButton></form></AppCard>
<AppCard class="lg:col-span-2 !p-0 overflow-hidden"><ul class="divide-y divide-line">
<li v-for="p in plans" :key="p.id" class="flex flex-wrap justify-between gap-3 px-4 py-3">
<div><strong class="text-heading">{{ p.name_en }}</strong>
<p class="text-[13px]">{{ fmt(p.price) }} · {{ p.duration_days }} days
<span v-if="p.features?.all_courses"> · courses</span><span v-if="p.features?.all_tests"> · tests</span><span v-if="p.features?.all_materials"> · materials</span></p></div>
<div class="flex items-center gap-2"><AppBadge>{{ p.is_active ? 'Active' : 'Inactive' }}</AppBadge>
<AppButton size="sm" variant="outline" @click="router.patch(route('admin.finance.student-plans.toggle', p.id))">{{ p.is_active ? 'Deactivate' : 'Activate' }}</AppButton></div></li>
<li v-if="!plans.length" class="px-4 py-6 text-sm">No student plans yet.</li></ul></AppCard>
</div></AdminLayout></template>
