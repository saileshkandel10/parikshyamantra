<script setup>
import { inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
const props = defineProps({ packages: Array, courses: Array, tests: Array, materials: Array });
const route = inject('route');
const fmt = (n) => 'NPR ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
const form = useForm({ type: 'test_package', title_en: '', title_ne: '', description_en: '',
  price: '', compare_price: '', validity_days: '', status: 'published', items: [] });
const pickType = ref('exam_test'); const pickId = ref('');
const pickOptions = () => (pickType.value === 'course' ? props.courses
  : pickType.value === 'exam_test' ? props.tests : props.materials)
  .map(x => ({ value: x.id, label: x.title_en }));
const addItem = () => { if (pickId.value) form.items.push({ type: pickType.value, id: Number(pickId.value) }); };
const submit = () => form.post(route('admin.finance.packages.store'), { preserveScroll: true, onSuccess: () => form.reset() });
const setStatus = (p, status) => router.patch(route('admin.finance.packages.status', p.id), { status }, { preserveScroll: true });
</script>
<template>
<Head title="Packages" /><AdminLayout>
<PageHeader title="Product packages" subtitle="Test, material and course bundles. Teacher drafts appear here for publishing." />
<div class="grid gap-4 lg:grid-cols-3">
<AppCard class="h-fit"><h2 class="mb-3 font-bold text-heading">New package</h2>
<form class="space-y-3" @submit.prevent="submit">
<AppSelect v-model="form.type" label="Type" :options="[{value:'test_package',label:'Test package'},{value:'material_package',label:'Material package'},{value:'course_package',label:'Course package'}]" />
<AppInput v-model="form.title_en" label="Title (English)" required />
<AppInput v-model="form.title_ne" label="Title (Nepali)" required />
<AppTextarea v-model="form.description_en" label="Description" />
<AppInput v-model="form.price" type="number" step="0.01" label="Price NPR" required />
<AppInput v-model="form.compare_price" type="number" step="0.01" label="Compare price (optional)" />
<AppInput v-model="form.validity_days" type="number" label="Validity days (optional)" />
<AppSelect v-model="form.status" label="Status" :options="[{value:'draft',label:'Draft'},{value:'published',label:'Published'},{value:'archived',label:'Archived'}]" />
<div class="rounded-xl border border-line p-3">
<p class="mb-2 text-sm font-semibold text-heading">Included items ({{ form.items.length }})</p>
<AppSelect v-model="pickType" label="Item type" :options="[{value:'course',label:'Course'},{value:'exam_test',label:'Test'},{value:'study_material',label:'Study material'}]" />
<AppSelect v-model="pickId" label="Item" :options="pickOptions()" />
<AppButton type="button" variant="outline" class="mt-2" @click="addItem">Add item</AppButton>
<ul class="mt-2 space-y-1 text-sm"><li v-for="(i,idx) in form.items" :key="idx">{{ i.type }} #{{ i.id }}
<button type="button" class="font-semibold text-red-600" @click="form.items.splice(idx,1)">remove</button></li></ul></div>
<AppButton type="submit" class="w-full" :loading="form.processing">Create package</AppButton></form></AppCard>
<AppCard class="lg:col-span-2 !p-0 overflow-hidden"><ul class="divide-y divide-line">
<li v-for="p in packages" :key="p.id" class="flex flex-wrap justify-between gap-3 px-4 py-3">
<div><strong class="text-heading">{{ p.title_en }}</strong>
<p class="text-[13px] capitalize">{{ p.type.replace('_',' ') }} · {{ p.items.length }} items · {{ fmt(p.price) }}</p></div>
<div class="flex items-center gap-2"><AppBadge class="capitalize">{{ p.status }}</AppBadge>
<AppButton v-if="p.status !== 'published'" size="sm" @click="setStatus(p,'published')">Publish</AppButton>
<AppButton v-if="p.status === 'published'" size="sm" variant="outline" @click="setStatus(p,'archived')">Archive</AppButton></div></li>
<li v-if="!packages.length" class="px-4 py-6 text-sm">No packages yet.</li></ul></AppCard>
</div></AdminLayout></template>
