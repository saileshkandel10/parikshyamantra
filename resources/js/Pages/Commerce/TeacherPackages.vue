<script setup>
import { inject, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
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
    price: '', validity_days: '', items: [] });
const pickType = ref('exam_test'); const pickId = ref('');
const pickOptions = () => (pickType.value === 'course' ? props.courses
    : pickType.value === 'exam_test' ? props.tests : props.materials)
    .map(x => ({ value: x.id, label: x.title_en }));
const addItem = () => { if (pickId.value) form.items.push({ type: pickType.value, id: Number(pickId.value) }); };
</script>
<template>
    <Head title="My packages" />
    <TeacherLayout>
        <PageHeader title="My packages"
            subtitle="Bundle your own published courses, tests and materials. Drafts are reviewed and published by admin; you earn commission on sales." />
        <div class="grid gap-4 lg:grid-cols-3">
            <AppCard class="h-fit"><h2 class="mb-3 font-bold text-heading">New package draft</h2>
                <form class="space-y-3" @submit.prevent="form.post(route('teacher.packages.store'), { preserveScroll: true, onSuccess: () => form.reset() })">
                    <AppSelect v-model="form.type" label="Type" :options="[{value:'test_package',label:'Test package'},{value:'material_package',label:'Material package'},{value:'course_package',label:'Course package'}]" />
                    <AppInput v-model="form.title_en" label="Title (English)" required />
                    <AppInput v-model="form.title_ne" label="Title (Nepali)" required />
                    <AppTextarea v-model="form.description_en" label="Description" />
                    <AppInput v-model="form.price" type="number" step="0.01" label="Price NPR" required />
                    <AppInput v-model="form.validity_days" type="number" label="Validity days (optional)" />
                    <div class="rounded-xl border border-line p-3">
                        <p class="mb-2 text-sm font-semibold text-heading">Your items ({{ form.items.length }})</p>
                        <AppSelect v-model="pickType" label="Item type" :options="[{value:'course',label:'Course'},{value:'exam_test',label:'Test'},{value:'study_material',label:'Study material'}]" />
                        <AppSelect v-model="pickId" label="Item" :options="pickOptions()" />
                        <AppButton type="button" variant="outline" class="mt-2" @click="addItem">Add item</AppButton>
                        <ul class="mt-2 space-y-1 text-sm"><li v-for="(i, idx) in form.items" :key="idx">{{ i.type }} #{{ i.id }}
                            <button type="button" class="font-semibold text-red-600" @click="form.items.splice(idx, 1)">remove</button></li></ul>
                    </div>
                    <AppButton type="submit" class="w-full" :loading="form.processing">Create draft</AppButton>
                </form></AppCard>
            <AppCard class="lg:col-span-2 !p-0 overflow-hidden"><ul class="divide-y divide-line">
                <li v-for="p in packages" :key="p.id" class="flex flex-wrap justify-between gap-3 px-4 py-3">
                    <div><strong class="text-heading">{{ p.title_en }}</strong>
                        <p class="text-[13px] capitalize">{{ p.type.replace('_', ' ') }} · {{ p.items_count }} items · {{ fmt(p.price) }}</p></div>
                    <AppBadge class="capitalize">{{ p.status }}</AppBadge></li>
                <li v-if="!packages.length" class="px-4 py-6 text-sm">No packages yet.</li></ul></AppCard>
        </div>
    </TeacherLayout>
</template>
