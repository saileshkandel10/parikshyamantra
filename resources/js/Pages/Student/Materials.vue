<script setup>
import { inject, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppButton from '@/Components/AppButton.vue';
import MaterialCard from '@/Components/Student/MaterialCard.vue';
const props = defineProps({ materials: Object, filters: Object, subjects: Array, examinations: Array });
const route = inject('route');
const search = ref(props.filters.search ?? '');
const subjectId = ref(props.filters.subject_id ?? '');
const examinationId = ref(props.filters.examination_id ?? '');
const type = ref(props.filters.material_type ?? '');
function apply() {
    router.get(route('student.materials.index'),
        { search: search.value || undefined, subject_id: subjectId.value || undefined,
          examination_id: examinationId.value || undefined, material_type: type.value || undefined },
        { preserveState: true, replace: true });
}
</script>
<template>
    <Head title="Study materials" />
    <StudentLayout>
        <PageHeader title="Study materials" subtitle="Notes, PDFs and slides for your examinations." />
        <form class="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_180px_200px_150px_auto]" @submit.prevent="apply">
            <AppInput v-model="search" label="Search" placeholder="Search materials…" />
            <AppSelect v-model="subjectId" label="Subject"
                :options="[{ value: '', label: 'All subjects' }, ...subjects.map(s => ({ value: s.id, label: s.name_en }))]" />
            <AppSelect v-model="examinationId" label="Examination"
                :options="[{ value: '', label: 'All examinations' }, ...examinations.map(e => ({ value: e.id, label: e.name_en }))]" />
            <AppSelect v-model="type" label="Type"
                :options="[{ value: '', label: 'All types' }, { value: 'pdf', label: 'PDF' }, { value: 'note', label: 'Note' }, { value: 'slides', label: 'Slides' }, { value: 'other', label: 'Other' }]" />
            <div class="flex items-end"><AppButton type="submit" variant="outline">Filter</AppButton></div>
        </form>
        <AppEmptyState v-if="!materials.data.length" title="No study materials found"
            description="Published materials will appear here." />
        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <MaterialCard v-for="m in materials.data" :key="m.id" :material="m" />
        </div>
        <AppPagination :links="materials.links" class="mt-5" />
    </StudentLayout>
</template>
