<script setup>
import { computed, inject, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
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
const props = defineProps({ portal: String, courses: Object, filters: Object });
const route = inject('route');
const Layout = computed(() => props.portal === 'teacher' ? TeacherLayout : AdminLayout);
const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? '');
function apply() {
    router.get(route(`${props.portal}.courses.index`),
        { search: search.value || undefined, status: status.value || undefined },
        { preserveState: true, replace: true });
}
function destroy(c) {
    if (confirm(`Delete course “${c.title_en}”?`)) router.delete(route(`${props.portal}.courses.destroy`, c.id));
}
</script>
<template>
    <Head title="Courses" />
    <Layout>
        <PageHeader title="Courses" subtitle="Minimal course management for the student portal. Full LMS authoring arrives in a later phase.">
            <template #actions><AppButton :href="route(`${portal}.courses.create`)">New course</AppButton></template>
        </PageHeader>
        <form class="mb-5 grid gap-3 sm:grid-cols-[1fr_180px_auto]" @submit.prevent="apply">
            <AppInput v-model="search" label="Search" placeholder="Search courses…" />
            <AppSelect v-model="status" label="Status"
                :options="[{ value: '', label: 'All statuses' }, { value: 'draft', label: 'Draft' }, { value: 'published', label: 'Published' }, { value: 'archived', label: 'Archived' }]" />
            <div class="flex items-end"><AppButton type="submit" variant="outline">Filter</AppButton></div>
        </form>
        <AppEmptyState v-if="!courses.data.length" title="No courses yet" description="Create your first course, then add video or text lessons." />
        <div v-else class="grid gap-4 md:grid-cols-2">
            <AppCard v-for="c in courses.data" :key="c.id">
                <div class="flex flex-wrap gap-2">
                    <AppBadge class="capitalize">{{ c.status }}</AppBadge>
                    <AppBadge v-if="c.access_type === 'paid'" variant="accent">Paid · {{ c.currency }} {{ c.price }}</AppBadge>
                    <AppBadge v-else>Free</AppBadge>
                </div>
                <Link :href="route(`${portal}.courses.show`, c.id)" class="mt-2 block text-lg font-semibold text-heading hover:text-primary">{{ c.title_en }}</Link>
                <p class="text-sm">{{ c.title_ne }}</p>
                <p class="mt-2 text-sm">{{ c.lessons_count }} lessons · {{ c.enrollments_count }} enrollments</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <AppButton size="sm" :href="route(`${portal}.courses.show`, c.id)">Manage lessons</AppButton>
                    <AppButton size="sm" variant="outline" :href="route(`${portal}.courses.edit`, c.id)">Edit</AppButton>
                    <AppButton size="sm" variant="ghost" @click="destroy(c)">Delete</AppButton>
                </div>
            </AppCard>
        </div>
        <AppPagination :links="courses.links" class="mt-5" />
    </Layout>
</template>
