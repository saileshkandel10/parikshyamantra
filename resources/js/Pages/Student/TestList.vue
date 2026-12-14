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
import TestCard from '@/Components/Student/TestCard.vue';
const props = defineProps({ title: String, tests: Object, filters: Object, examinations: Array });
const route = inject('route');
const search = ref(props.filters.search ?? '');
const examinationId = ref(props.filters.examination_id ?? '');
function apply() {
    const name = route().current('student.practice-tests') ? 'student.practice-tests' : 'student.mock-tests';
    router.get(route(name), { search: search.value || undefined, examination_id: examinationId.value || undefined },
        { preserveState: true, replace: true });
}
</script>
<template>
    <Head :title="title" />
    <StudentLayout>
        <PageHeader :title="title" subtitle="Published tests available to you. Paid tests stay locked until payments are enabled." />
        <form class="mb-5 grid gap-3 sm:grid-cols-[1fr_220px_auto]" @submit.prevent="apply">
            <AppInput v-model="search" label="Search" placeholder="Search tests…" />
            <AppSelect v-model="examinationId" label="Examination"
                :options="[{ value: '', label: 'All examinations' }, ...examinations.map(e => ({ value: e.id, label: e.name_en }))]" />
            <div class="flex items-end"><AppButton type="submit" variant="outline">Filter</AppButton></div>
        </form>
        <AppEmptyState v-if="!tests.data.length" :title="`No ${title.toLowerCase()} available`"
            description="Published tests will appear here. Set examination goals to get matched recommendations." />
        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <TestCard v-for="t in tests.data" :key="t.id" :test="t" />
        </div>
        <AppPagination :links="tests.links" class="mt-5" />
    </StudentLayout>
</template>
