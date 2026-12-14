<script setup>
import { computed, inject } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
const props = defineProps({ portal: String, course: { type: Object, default: null }, examinations: Array, categories: Array, subjects: Array });
const route = inject('route');
const Layout = computed(() => props.portal === 'teacher' ? TeacherLayout : AdminLayout);
const c = props.course ?? {};
const form = useForm({
    title_en: c.title_en ?? '', title_ne: c.title_ne ?? '', slug: c.slug ?? '',
    description_en: c.description_en ?? '', description_ne: c.description_ne ?? '',
    examination_id: c.examination_id ?? '', examination_category_id: c.examination_category_id ?? '',
    subject_id: c.subject_id ?? '', level: c.level ?? 'all', language_mode: c.language_mode ?? 'bilingual',
    access_type: c.access_type ?? 'free', price: c.price ?? '', compare_at_price: c.compare_at_price ?? '', status: c.status ?? 'draft', owner_type: c.owner_type ?? '',
    certificate_enabled: !!c.certificate_enabled, sort_order: c.sort_order ?? 0,
});
function submit() {
    if (props.course) form.put(route(`${props.portal}.courses.update`, props.course.id));
    else form.post(route(`${props.portal}.courses.store`));
}
const opt = (arr) => arr.map(v => ({ value: v, label: v.replaceAll('_', ' ') }));
</script>
<template>
    <Head :title="course ? 'Edit course' : 'New course'" />
    <Layout>
        <PageHeader :title="course ? 'Edit course' : 'New course'" subtitle="Students see published courses in their portal." />
        <form class="space-y-4" @submit.prevent="submit">
            <AppCard><div class="grid gap-4 md:grid-cols-2">
                <AppInput v-model="form.title_en" label="Title (English)" required :error="form.errors.title_en" />
                <AppInput v-model="form.title_ne" label="Title (Nepali)" required :error="form.errors.title_ne" />
                <AppInput v-model="form.slug" label="Slug (optional)" :error="form.errors.slug" />
                <AppSelect v-model="form.status" label="Status" :options="opt(['draft','submitted','under_review','approved','published','rejected','changes_requested','archived'])" />
                <AppSelect v-model="form.owner_type" label="Ownership"
                    :options="[{value:'',label:'Default for my role'},{value:'platform',label:'Platform-owned'},{value:'teacher',label:'Teacher-owned'},{value:'organization',label:'Organization-owned'}]" />
                <p class="text-sm md:col-span-2">Teachers create drafts and submit for review from the course page; reviewers approve and publish. Paid courses are sold through admin-verified manual orders until a payment gateway is connected.</p>
                <AppTextarea v-model="form.description_en" label="Description (English)" />
                <AppTextarea v-model="form.description_ne" label="Description (Nepali)" />
                <AppSelect v-model="form.examination_id" label="Examination"
                    :options="[{ value: '', label: 'None' }, ...examinations.map(e => ({ value: e.id, label: e.name_en }))]" />
                <AppSelect v-model="form.examination_category_id" label="Category"
                    :options="[{ value: '', label: 'None' }, ...categories.map(x => ({ value: x.id, label: x.name_en }))]" />
                <AppSelect v-model="form.subject_id" label="Subject"
                    :options="[{ value: '', label: 'None' }, ...subjects.map(s => ({ value: s.id, label: s.name_en }))]" />
                <AppSelect v-model="form.level" label="Level" :options="opt(['beginner', 'intermediate', 'advanced', 'all'])" />
                <AppSelect v-model="form.language_mode" label="Language" :options="opt(['en', 'ne', 'bilingual'])" />
                <AppSelect v-model="form.access_type" label="Access" :options="opt(['free', 'paid'])" />
                <AppInput v-if="form.access_type === 'paid'" v-model="form.price" type="number" step="any" label="Price (NPR)"
                    hint="Sold via admin-verified manual orders until a gateway is connected." />
                <AppInput v-if="form.access_type === 'paid'" v-model="form.compare_at_price" type="number" step="any" label="Original price (NPR, optional)"
                    hint="Shown struck-through with a discount badge on the public catalogue when higher than the price." />
                <AppInput v-model="form.sort_order" type="number" label="Sort order" />
                <label class="flex min-h-[44px] items-center gap-2 text-sm font-medium text-heading">
                    <input v-model="form.certificate_enabled" type="checkbox" class="h-5 w-5 accent-[var(--primary)]" />
                    Issue certificate on completion
                </label>
            </div></AppCard>
            <div class="flex gap-2">
                <AppButton type="submit" :loading="form.processing">{{ course ? 'Save course' : 'Create course' }}</AppButton>
                <AppButton variant="outline" :href="route(`${portal}.courses.index`)">Cancel</AppButton>
            </div>
        </form>
    </Layout>
</template>
