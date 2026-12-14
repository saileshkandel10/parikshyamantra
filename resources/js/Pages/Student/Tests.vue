<script setup>
import { Head } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import TestCard from '@/Components/Student/TestCard.vue';
defineProps({ tests: Object });
</script>
<template>
    <Head title="Tests" />
    <StudentLayout>
        <PageHeader title="Tests" subtitle="Published practice, mock and examination tests available to you." />
        <AppEmptyState v-if="!tests.data.length" title="No tests available" description="Published tests will appear here." />
        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <TestCard v-for="t in tests.data" :key="t.id"
                :test="{ ...t, test_type: t.test_type ?? 'mock', question_count: t.test_questions_count, bookmarked: !!t.bookmarked }" />
        </div>
        <AppPagination :links="tests.links" class="mt-5" />
    </StudentLayout>
</template>
