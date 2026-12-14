<script setup>
import { inject } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import InstitutionLayout from '@/Layouts/InstitutionLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';

const props = defineProps({
    organization: { type: Object, required: true },
    assignments: { type: Array, default: () => [] },
    availableCourses: { type: Array, default: () => [] },
    groups: { type: Array, default: () => [] },
    canAssign: { type: Boolean, default: false },
});
const route = inject('route');
const slug = props.organization.slug;

const form = useForm({ course_id: '', group_id: '' });
function assign() {
    form.post(route('institution.org.courses.assign', slug),
        { preserveScroll: true, onSuccess: () => form.reset() });
}
function unassign(a) {
    if (confirm(`Unassign "${a.course?.title_en}"? Organization-sourced enrollments will be cancelled.`)) {
        router.delete(route('institution.org.courses.unassign', [slug, a.id]), { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="`${organization.name} courses`" />
    <InstitutionLayout>
        <PageHeader title="Courses" subtitle="Assign published courses to the whole institution or a group. Students are enrolled automatically, including new members." />

        <AppCard v-if="canAssign" class="mb-6">
            <template #header><h3>Assign course</h3></template>
            <form class="grid gap-4 sm:grid-cols-3" @submit.prevent="assign">
                <AppSelect v-model="form.course_id" label="Course" required :error="form.errors.course_id"
                    :options="[{ value: '', label: 'Select course' },
                        ...availableCourses.map((c) => ({ value: c.id, label: `${c.title_en} (${c.access_type}${c.organization_id === organization.id ? ', yours' : ''})` }))]" />
                <AppSelect v-model="form.group_id" label="Audience"
                    :options="[{ value: '', label: 'Whole institution' },
                        ...groups.map((g) => ({ value: g.id, label: `${g.name_en} (${g.code})` }))]" />
                <div class="flex items-end"><AppButton type="submit" :loading="form.processing">Assign & enroll</AppButton></div>
            </form>
            <p class="mt-3 text-sm text-body">Free platform courses and your own institution courses can be assigned. Paid third-party courses need licensing, which arrives with the payments phase.</p>
        </AppCard>

        <AppCard :padded="false">
            <template #header><h3>Active assignments ({{ assignments.length }})</h3></template>
            <ul v-if="assignments.length" class="divide-y divide-line">
                <li v-for="a in assignments" :key="a.id" class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                    <div>
                        <p class="text-sm font-semibold text-heading">{{ a.course?.title_en }}</p>
                        <p class="text-sm text-body">
                            {{ a.group ? `Group: ${a.group.name_en}` : 'Whole institution' }}
                            · {{ a.enrolled }} enrolled
                        </p>
                    </div>
                    <div class="flex items-center gap-3">
                        <AppBadge variant="neutral" class="capitalize">{{ a.course?.access_type }}</AppBadge>
                        <button v-if="canAssign" type="button" class="min-h-[40px] text-sm font-semibold text-red-600" @click="unassign(a)">Unassign</button>
                    </div>
                </li>
            </ul>
            <div v-else class="p-5">
                <AppEmptyState title="No courses assigned" description="Assign a published course to enroll your students automatically." />
            </div>
        </AppCard>
    </InstitutionLayout>
</template>
