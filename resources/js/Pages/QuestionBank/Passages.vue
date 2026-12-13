<script setup>
import { computed, inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
import AppModal from '@/Components/AppModal.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    portal: { type: String, required: true },
    passages: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    organizations: { type: Array, default: () => [] },
});
const route = inject('route');
const Layout = computed(() => (props.portal === 'teacher' ? TeacherLayout : AdminLayout));
const search = ref(props.filters.search ?? '');
const showForm = ref(false);
const editing = ref(null);
const deleting = ref(null);

const form = useForm({
    title_en: '', title_ne: '', body_en: '', body_ne: '',
    source_title: '', source_url: '', organization_id: '', is_active: true,
});
function openCreate() {
    editing.value = null;
    form.reset();
    showForm.value = true;
}
function openEdit(passage) {
    editing.value = passage;
    Object.assign(form, {
        title_en: passage.title_en ?? '', title_ne: passage.title_ne ?? '',
        body_en: passage.body_en ?? '', body_ne: passage.body_ne ?? '',
        source_title: passage.source_title ?? '', source_url: passage.source_url ?? '',
        organization_id: passage.organization_id ?? '', is_active: passage.is_active,
    });
    showForm.value = true;
}
function submit() {
    const url = editing.value
        ? route(`${props.portal}.passages.update`, editing.value.id)
        : route(`${props.portal}.passages.store`);
    form.post(url, { preserveScroll: true, onSuccess: () => { showForm.value = false; } });
}
</script>

<template>
    <Head title="Passages" />
    <component :is="Layout">
        <PageHeader title="Passages" subtitle="Reusable reading passages attachable to any question type.">
            <template #actions><AppButton @click="openCreate">New passage</AppButton></template>
        </PageHeader>

        <AppCard class="mb-5">
            <form class="flex flex-wrap items-end gap-3"
                @submit.prevent="router.get(route(`${portal}.passages.index`), { search: search || undefined }, { preserveState: true })">
                <AppInput v-model="search" label="Search" placeholder="Title or body (EN/NE)" class="min-w-64 flex-1" />
                <AppButton type="submit">Search</AppButton>
            </form>
        </AppCard>

        <AppCard :padded="false">
            <AppEmptyState v-if="passages.data.length === 0" title="No passages yet" description="Create a passage, then attach it from the question form." />
            <ul v-else class="divide-y divide-line">
                <li v-for="passage in passages.data" :key="passage.id" class="px-5 py-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-semibold text-heading">{{ passage.title_en || passage.title_ne || `Passage #${passage.id}` }}</p>
                            <p class="line-clamp-2 text-sm">{{ passage.body_en || passage.body_ne }}</p>
                            <p class="mt-1 text-[12px]">{{ passage.questions_count }} question(s) · by {{ passage.owner }}
                                <AppBadge v-if="!passage.is_active" variant="neutral" class="ml-1">Inactive</AppBadge></p>
                        </div>
                        <div v-if="passage.can_update" class="flex gap-2">
                            <AppButton size="sm" variant="outline" @click="openEdit(passage)">Edit</AppButton>
                            <AppButton size="sm" variant="accent" @click="deleting = passage">Delete</AppButton>
                        </div>
                    </div>
                </li>
            </ul>
        </AppCard>
        <AppPagination class="mt-5" :links="passages.links" />

        <AppModal v-model="showForm" :title="editing ? 'Edit passage' : 'New passage'">
            <div class="grid gap-4">
                <AppInput v-model="form.title_en" label="Title (English)" />
                <AppInput v-model="form.title_ne" label="शीर्षक (नेपाली)" />
                <AppTextarea v-model="form.body_en" label="Passage (English)" :rows="5" :error="form.errors.body_en" />
                <AppTextarea v-model="form.body_ne" label="अनुच्छेद (नेपाली)" :rows="5" />
                <AppInput v-model="form.source_title" label="Source title" />
                <AppInput v-model="form.source_url" label="Source URL" type="url" :error="form.errors.source_url" />
                <AppSelect v-model="form.organization_id" label="Organization (optional)"
                    :options="[{ value: '', label: 'None' }, ...organizations.map((o) => ({ value: o.id, label: o.name }))]" />
                <label class="flex min-h-[44px] items-center gap-2 text-sm font-semibold">
                    <input v-model="form.is_active" type="checkbox" class="h-5 w-5 accent-[#5A4BDA]" /> Active
                </label>
            </div>
            <template #footer>
                <div class="flex justify-end gap-2">
                    <AppButton variant="outline" @click="showForm = false">Cancel</AppButton>
                    <AppButton :loading="form.processing" @click="submit">{{ editing ? 'Save' : 'Create' }}</AppButton>
                </div>
            </template>
        </AppModal>

        <ConfirmModal :model-value="!!deleting" title="Delete passage?"
            message="It will move to trash. Questions keep their passage snapshot in version history."
            confirm-label="Delete" danger
            @update:model-value="deleting = null"
            @confirm="router.delete(route(`${portal}.passages.destroy`, deleting.id), { preserveScroll: true, onSuccess: () => { deleting = null; } })" />
    </component>
</template>
