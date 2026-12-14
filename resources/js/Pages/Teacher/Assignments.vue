<script setup>
import { inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
const props = defineProps({ portal: String, assignments: Object, courses: Array });
const route = inject('route');
const Layout = props.portal === 'admin' ? AdminLayout : TeacherLayout;
const editing = ref(null);
const form = useForm({ course_id: props.courses[0]?.id ?? '', title_en: '', title_ne: '',
    instructions_en: '', instructions_ne: '', due_at: '', max_marks: 100,
    allow_file: true, allow_text: true, status: 'published' });
function startEdit(a) {
    editing.value = a.id;
    Object.assign(form, { course_id: a.course_id, title_en: a.title_en, title_ne: a.title_ne ?? '',
        instructions_en: a.instructions_en ?? '', instructions_ne: a.instructions_ne ?? '',
        due_at: a.due_at ? a.due_at.slice(0, 16) : '', max_marks: a.max_marks,
        allow_file: a.allow_file, allow_text: a.allow_text, status: a.status });
}
function cancel() { editing.value = null; form.reset(); }
function submit() {
    const opts = { preserveScroll: true, onSuccess: () => cancel() };
    if (editing.value) form.patch(route(`${props.portal}.assignments.update`, editing.value), opts);
    else form.post(route(`${props.portal}.assignments.store`), opts);
}
function destroy(a) {
    if (confirm(`Delete assignment "${a.title_en}"?`))
        router.delete(route(`${props.portal}.assignments.destroy`, a.id), { preserveScroll: true });
}
</script>
<template>
    <Head title="Assignments" />
    <component :is="Layout">
        <PageHeader title="Assignments" subtitle="Create assignments and grade student submissions." />
        <div class="grid gap-5 lg:grid-cols-[380px_1fr]">
            <AppCard class="h-fit">
                <h2 class="mb-4 text-lg">{{ editing ? 'Edit assignment' : 'New assignment' }}</h2>
                <form class="space-y-4" @submit.prevent="submit">
                    <AppSelect v-model="form.course_id" label="Course" required
                        :options="courses.map(c => ({ value: c.id, label: c.title_en }))" :error="form.errors.course_id" />
                    <AppInput v-model="form.title_en" label="Title (English)" required :error="form.errors.title_en" />
                    <AppInput v-model="form.title_ne" label="Title (Nepali)" required :error="form.errors.title_ne" />
                    <AppTextarea v-model="form.instructions_en" label="Instructions (English)" />
                    <AppTextarea v-model="form.instructions_ne" label="Instructions (Nepali)" />
                    <div class="grid grid-cols-2 gap-3">
                        <AppInput v-model="form.due_at" type="datetime-local" label="Due date" />
                        <AppInput v-model="form.max_marks" type="number" step="any" label="Max marks" />
                    </div>
                    <AppSelect v-model="form.status" label="Status"
                        :options="[{value:'published',label:'Published'},{value:'draft',label:'Draft'}]" />
                    <label class="flex items-center gap-2 text-sm font-medium text-heading">
                        <input v-model="form.allow_file" type="checkbox" class="h-5 w-5" /> Allow file upload</label>
                    <label class="flex items-center gap-2 text-sm font-medium text-heading">
                        <input v-model="form.allow_text" type="checkbox" class="h-5 w-5" /> Allow text answer</label>
                    <div class="flex gap-2">
                        <AppButton type="submit" :loading="form.processing">{{ editing ? 'Save' : 'Create' }}</AppButton>
                        <AppButton v-if="editing" type="button" variant="outline" @click="cancel">Cancel</AppButton>
                    </div>
                </form>
            </AppCard>
            <section>
                <AppEmptyState v-if="!assignments.data.length" title="No assignments yet" />
                <div v-else class="space-y-4">
                    <AppCard v-for="a in assignments.data" :key="a.id">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="font-semibold text-heading">{{ a.title_en }}</p>
                                <p class="text-sm">{{ a.course?.title_en }} · max {{ a.max_marks }} marks
                                    <span v-if="a.due_at"> · due {{ new Date(a.due_at).toLocaleString() }}</span></p>
                                <p class="text-sm">{{ a.submissions_count }} submission(s) · {{ a.ungraded_count }} to grade</p>
                            </div>
                            <AppBadge class="capitalize">{{ a.status }}</AppBadge>
                        </div>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <AppButton size="sm" :href="route(`${portal}.assignments.submissions`, a.id)">Grade submissions</AppButton>
                            <AppButton size="sm" variant="outline" @click="startEdit(a)">Edit</AppButton>
                            <AppButton size="sm" variant="outline" @click="destroy(a)">Delete</AppButton>
                        </div>
                    </AppCard>
                </div>
                <AppPagination :links="assignments.links" class="mt-5" />
            </section>
        </div>
    </component>
</template>
