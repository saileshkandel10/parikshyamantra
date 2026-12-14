<script setup>
import { Head } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import TestCard from '@/Components/Student/TestCard.vue';
import CourseCard from '@/Components/Student/CourseCard.vue';
import MaterialCard from '@/Components/Student/MaterialCard.vue';
import BookmarkButton from '@/Components/Student/BookmarkButton.vue';
defineProps({ tests: Array, courses: Array, materials: Array, questions: Array });
</script>
<template>
    <Head title="Bookmarks" />
    <StudentLayout>
        <PageHeader title="Bookmarks" subtitle="Tests, courses, materials and questions you saved." />
        <AppEmptyState v-if="!tests.length && !courses.length && !materials.length && !questions.length"
            title="No bookmarks yet" description="Tap Bookmark on any test, course or material to save it here." />
        <section v-if="tests.length" class="mb-8">
            <h2 class="mb-3 text-xl">Tests</h2>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3"><TestCard v-for="t in tests" :key="t.id" :test="t" /></div>
        </section>
        <section v-if="courses.length" class="mb-8">
            <h2 class="mb-3 text-xl">Courses</h2>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3"><CourseCard v-for="c in courses" :key="c.id" :course="c" /></div>
        </section>
        <section v-if="materials.length" class="mb-8">
            <h2 class="mb-3 text-xl">Study materials</h2>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3"><MaterialCard v-for="m in materials" :key="m.id" :material="m" /></div>
        </section>
        <section v-if="questions.length">
            <h2 class="mb-3 text-xl">Questions</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <AppCard v-for="q in questions" :key="q.id">
                    <p class="font-medium text-heading">{{ q.stem }}</p>
                    <p v-if="q.subject" class="mt-1 text-[13px]">{{ q.subject }}</p>
                    <div class="mt-3"><BookmarkButton type="question" :id="q.id" :bookmarked="true" /></div>
                </AppCard>
            </div>
        </section>
    </StudentLayout>
</template>
