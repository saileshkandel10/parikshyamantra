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
import CourseCard from '@/Components/Student/CourseCard.vue';
const props = defineProps({ myCourses: Array, catalog: Object, filters: Object, examinations: Array });
const route = inject('route');
const search = ref(props.filters.search ?? '');
const examinationId = ref(props.filters.examination_id ?? '');
const access = ref(props.filters.access_type ?? '');
function apply() {
    router.get(route('student.courses.index'),
        { search: search.value || undefined, examination_id: examinationId.value || undefined, access_type: access.value || undefined },
        { preserveState: true, replace: true });
}
</script>
<template>
    <Head title="My courses" />
    <StudentLayout>
        <PageHeader title="My courses" subtitle="Enrolled courses and the course catalogue." />
        <section>
            <h2 class="mb-3 text-xl">Enrolled</h2>
            <AppEmptyState v-if="!myCourses.length" title="No enrolled courses yet"
                description="Enroll in a free course below to start learning and tracking progress." />
            <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <CourseCard v-for="c in myCourses" :key="c.id" :course="c" />
            </div>
        </section>
        <section class="mt-10">
            <h2 class="mb-3 text-xl">Browse courses</h2>
            <form class="mb-5 grid gap-3 sm:grid-cols-[1fr_200px_160px_auto]" @submit.prevent="apply">
                <AppInput v-model="search" label="Search" placeholder="Search courses…" />
                <AppSelect v-model="examinationId" label="Examination"
                    :options="[{ value: '', label: 'All examinations' }, ...examinations.map(e => ({ value: e.id, label: e.name_en }))]" />
                <AppSelect v-model="access" label="Access"
                    :options="[{ value: '', label: 'Free & paid' }, { value: 'free', label: 'Free' }, { value: 'paid', label: 'Paid' }]" />
                <div class="flex items-end"><AppButton type="submit" variant="outline">Filter</AppButton></div>
            </form>
            <AppEmptyState v-if="!catalog.data.length" title="No courses found"
                description="Published courses will appear here." />
            <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <CourseCard v-for="c in catalog.data" :key="c.id" :course="c" />
            </div>
            <AppPagination :links="catalog.links" class="mt-5" />
        </section>
    </StudentLayout>
</template>
