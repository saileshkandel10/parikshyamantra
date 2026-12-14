<script setup>
import { inject, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import InstitutionLayout from '@/Layouts/InstitutionLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';

const props = defineProps({
    organization: { type: Object, required: true },
    groups: { type: Array, default: () => [] },
    examinations: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
    canManage: { type: Boolean, default: false },
});
const route = inject('route');
const slug = props.organization.slug;
const showForm = ref(false);

const form = useForm({
    name_en: '', name_ne: '', code: '', description: '',
    examination_id: '', examination_category_id: '',
    starts_on: '', ends_on: '', status: 'active',
});
function submit() {
    form.post(route('institution.org.groups.store', slug), {
        preserveScroll: true,
        onSuccess: () => { form.reset(); showForm.value = false; },
    });
}
</script>

<template>
    <Head :title="`${organization.name} groups`" />
    <InstitutionLayout>
        <PageHeader title="Groups / batches" subtitle="Batches with their own students, teachers, courses and schedules.">
            <template #actions>
                <AppButton v-if="canManage" @click="showForm = !showForm">{{ showForm ? 'Close' : 'New group' }}</AppButton>
            </template>
        </PageHeader>

        <AppCard v-if="showForm && canManage" class="mb-6">
            <template #header><h3>Create group / batch</h3></template>
            <form class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="submit">
                <AppInput v-model="form.name_en" label="Name (English)" required :error="form.errors.name_en" />
                <AppInput v-model="form.name_ne" label="Name (Nepali)" :error="form.errors.name_ne" />
                <AppInput v-model="form.code" label="Code (unique)" required placeholder="LOKSEWA-2082-A" :error="form.errors.code" />
                <AppSelect v-model="form.examination_category_id" label="Examination category"
                    :options="[{ value: '', label: 'None' }, ...categories.map((c) => ({ value: c.id, label: c.name_en }))]" />
                <AppSelect v-model="form.examination_id" label="Examination"
                    :options="[{ value: '', label: 'None' }, ...examinations.map((e) => ({ value: e.id, label: e.name_en }))]" />
                <AppSelect v-model="form.status" label="Status"
                    :options="[{ value: 'active', label: 'Active' }, { value: 'completed', label: 'Completed' }, { value: 'archived', label: 'Archived' }]" />
                <AppInput v-model="form.starts_on" label="Starts on" type="date" :error="form.errors.starts_on" />
                <AppInput v-model="form.ends_on" label="Ends on" type="date" :error="form.errors.ends_on" />
                <div class="flex items-end"><AppButton type="submit" :loading="form.processing">Create group</AppButton></div>
            </form>
        </AppCard>

        <div v-if="groups.length" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <AppCard v-for="group in groups" :key="group.id">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3>{{ group.name_en }}</h3>
                        <p v-if="group.name_ne" class="text-sm text-body">{{ group.name_ne }}</p>
                    </div>
                    <AppBadge :variant="group.status === 'active' ? 'success' : 'neutral'" class="capitalize">{{ group.status }}</AppBadge>
                </div>
                <p class="mt-2 text-sm text-body">
                    Code <span class="font-semibold text-heading">{{ group.code }}</span>
                    <span v-if="group.category"> · {{ group.category.name_en }}</span>
                    <span v-if="group.examination"> · {{ group.examination.name_en }}</span>
                </p>
                <p class="mt-1 text-sm text-body">{{ group.students_count }} students · {{ group.teachers_count }} teachers</p>
                <Link :href="route('institution.org.groups.show', [slug, group.id])"
                    class="mt-4 inline-block text-sm font-semibold text-primary">Open group</Link>
            </AppCard>
        </div>
        <AppEmptyState v-else title="No groups yet" description="Create your first batch, then add students and assign teachers.">
            <template v-if="canManage" #action><AppButton @click="showForm = true">Create group</AppButton></template>
        </AppEmptyState>
    </InstitutionLayout>
</template>
