<script setup>
import { computed, inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppTextarea from '@/Components/AppTextarea.vue';

const props = defineProps({ portal: String, materials: Object, courses: Array, examinations: Array, categories: Array, subjects: Array, topics: Array, resourceCategories: { type: Array, default: () => [] } });
const route = inject('route');
const Layout = computed(() => props.portal === 'teacher' ? TeacherLayout : AdminLayout);
const editingId = ref(null);
const blank = () => ({
    title_en: '', title_ne: '', description_en: '', description_ne: '',
    material_type: 'pdf', external_url: '', file: null,
    examination_id: '', examination_category_id: '', subject_id: '', topic_id: '', course_id: '',
    access: 'free', access_level: 'free', resource_category_id: '', price: '', language: 'bilingual', status: 'draft',
});
const form = useForm(blank());
function edit(m) {
    editingId.value = m.id;
    Object.assign(form, { ...blank(), ...m, file: null,
        examination_id: m.examination_id ?? '', examination_category_id: m.examination_category_id ?? '',
        subject_id: m.subject_id ?? '', topic_id: m.topic_id ?? '', course_id: m.course_id ?? '',
        external_url: m.external_url ?? '', access_level: m.access_level ?? m.access ?? 'free',
        resource_category_id: m.resource_category_id ?? '', price: m.price ?? '' });
    window.scrollTo({ top: 0, behavior: 'smooth' });
}
function cancelEdit() { editingId.value = null; Object.assign(form, blank()); form.clearErrors(); }
function submit() {
    const opts = { preserveScroll: true, forceFormData: true, onSuccess: () => cancelEdit() };
    if (editingId.value) form.post(route(`${props.portal}.materials.update`, editingId.value), opts);
    else form.post(route(`${props.portal}.materials.store`), opts);
}
function destroy(m) {
    if (confirm(`Delete material “${m.title_en}”?`))
        router.delete(route(`${props.portal}.materials.destroy`, m.id), { preserveScroll: true });
}
const topicOptions = computed(() => [
    { value: '', label: 'None' },
    ...props.topics.filter(t => !form.subject_id || t.subject_id == form.subject_id)
        .map(t => ({ value: t.id, label: t.name_en })),
]);
</script>
<template>
    <Head title="Study materials" />
    <Layout>
        <PageHeader title="Study materials" subtitle="Upload PDFs/notes or link external material. Files are stored privately and downloads are gated." />
        <div class="grid gap-5 lg:grid-cols-[1fr_380px]">
            <div>
                <AppEmptyState v-if="!materials.data.length" title="No materials yet" description="Add your first study material using the form." />
                <div v-else class="grid gap-4 md:grid-cols-2">
                    <AppCard v-for="m in materials.data" :key="m.id">
                        <div class="flex flex-wrap gap-2">
                            <AppBadge class="uppercase">{{ m.material_type }}</AppBadge>
                            <AppBadge class="capitalize" variant="neutral">{{ m.access_level || m.access }}</AppBadge>
                            <AppBadge class="capitalize">{{ m.status }}</AppBadge>
                        </div>
                        <h3 class="mt-2 text-lg">{{ m.title_en }}</h3>
                        <p class="text-sm">{{ m.title_ne }}</p>
                        <p class="mt-1 text-[13px]">
                            <span v-if="m.subject">{{ m.subject.name_en }} · </span>
                            <span v-if="m.course">{{ m.course.title_en }} · </span>
                            {{ m.download_count }} downloads
                        </p>
                        <div class="mt-3 flex gap-2">
                            <AppButton size="sm" variant="outline" @click="edit(m)">Edit</AppButton>
                            <AppButton size="sm" variant="ghost" @click="destroy(m)">Delete</AppButton>
                        </div>
                    </AppCard>
                </div>
                <AppPagination :links="materials.links" class="mt-5" />
            </div>

            <AppCard class="h-fit">
                <h2 class="mb-4 text-lg">{{ editingId ? 'Edit material' : 'Add material' }}</h2>
                <form class="space-y-4" @submit.prevent="submit">
                    <AppInput v-model="form.title_en" label="Title (English)" required :error="form.errors.title_en" />
                    <AppInput v-model="form.title_ne" label="Title (Nepali)" required :error="form.errors.title_ne" />
                    <AppTextarea v-model="form.description_en" label="Description (English)" />
                    <AppTextarea v-model="form.description_ne" label="Description (Nepali)" />
                    <AppSelect v-model="form.material_type" label="Type"
                        :options="[{ value: 'pdf', label: 'PDF' }, { value: 'note', label: 'Note' }, { value: 'slides', label: 'Slides' }, { value: 'other', label: 'Other' }]" />
                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-heading" for="material-file">File (max 20 MB)</label>
                        <input id="material-file" type="file" class="min-h-[44px] w-full rounded-xl border border-line bg-white px-3 py-2 text-sm"
                            @input="form.file = $event.target.files[0]" />
                        <p v-if="form.errors.file" class="mt-1 text-[13px] font-medium text-red-600">{{ form.errors.file }}</p>
                    </div>
                    <AppInput v-model="form.external_url" label="Or external URL" placeholder="https://…" :error="form.errors.external_url" />
                    <AppSelect v-model="form.access_level" label="Access"
                        :options="[{ value: 'free', label: 'Free' }, { value: 'registered', label: 'Registered users' }, { value: 'enrolled', label: 'Enrolled in linked course' }, { value: 'paid', label: 'Paid' }]" />
                    <AppSelect v-model="form.resource_category_id" label="Resource category"
                        :options="[{ value: '', label: 'None' }, ...resourceCategories.map(c => ({ value: c.id, label: c.name_en }))]" />
                    <AppInput v-model="form.price" label="Price (NPR, paid only)" type="number" />
                    <AppSelect v-model="form.course_id" label="Linked course"
                        :options="[{ value: '', label: 'None' }, ...courses.map(c => ({ value: c.id, label: c.title_en }))]" :error="form.errors.course_id" />
                    <AppSelect v-model="form.examination_id" label="Examination"
                        :options="[{ value: '', label: 'None' }, ...examinations.map(e => ({ value: e.id, label: e.name_en }))]" />
                    <AppSelect v-model="form.examination_category_id" label="Category"
                        :options="[{ value: '', label: 'None' }, ...categories.map(c => ({ value: c.id, label: c.name_en }))]" />
                    <AppSelect v-model="form.subject_id" label="Subject"
                        :options="[{ value: '', label: 'None' }, ...subjects.map(s => ({ value: s.id, label: s.name_en }))]" />
                    <AppSelect v-model="form.topic_id" label="Topic" :options="topicOptions" />
                    <AppSelect v-model="form.status" label="Status"
                        :options="[{ value: 'draft', label: 'Draft' }, { value: 'submitted', label: 'Submit for review' }, { value: 'published', label: 'Published (publishers only)' }]" />
                    <div class="flex gap-2">
                        <AppButton type="submit" :loading="form.processing">{{ editingId ? 'Save material' : 'Add material' }}</AppButton>
                        <AppButton v-if="editingId" variant="outline" @click="cancelEdit">Cancel</AppButton>
                    </div>
                </form>
            </AppCard>
        </div>
    </Layout>
</template>
