<script setup>
import { computed, inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppTextarea from '@/Components/AppTextarea.vue';

const props = defineProps({ portal: String, course: Object, enrollmentsCount: Number });
const route = inject('route');
const Layout = computed(() => props.portal === 'teacher' ? TeacherLayout : AdminLayout);
const editingId = ref(null);

const blank = () => ({
    title_en: '', title_ne: '', description_en: '', description_ne: '',
    lesson_type: 'video', video_url: '', body_en: '', body_ne: '',
    duration_minutes: '', sort_order: 0, is_free_preview: false, status: 'published',
});
const form = useForm(blank());
const enrollForm = useForm({ email: '' });

function edit(lesson) {
    editingId.value = lesson.id;
    Object.assign(form, { ...blank(), ...lesson, duration_minutes: lesson.duration_minutes ?? '', video_url: lesson.video_url ?? '' });
    window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' });
}
function cancelEdit() { editingId.value = null; form.reset(); Object.assign(form, blank()); }
function submit() {
    const opts = { preserveScroll: true, onSuccess: () => cancelEdit() };
    if (editingId.value) form.put(route(`${props.portal}.courses.lessons.update`, [props.course.id, editingId.value]), opts);
    else form.post(route(`${props.portal}.courses.lessons.store`, props.course.id), opts);
}
function destroy(lesson) {
    if (confirm(`Delete lesson “${lesson.title_en}”?`))
        router.delete(route(`${props.portal}.courses.lessons.destroy`, [props.course.id, lesson.id]), { preserveScroll: true });
}
function enroll() {
    enrollForm.post(route(`${props.portal}.courses.enroll-student`, props.course.id),
        { preserveScroll: true, onSuccess: () => enrollForm.reset() });
}
</script>
<template>
    <Head :title="course.title_en" />
    <Layout>
        <PageHeader :title="course.title_en" :subtitle="course.title_ne">
            <template #actions>
                <AppButton variant="outline" :href="route(`${portal}.courses.edit`, course.id)">Edit course</AppButton>
                <AppButton variant="ghost" :href="route(`${portal}.courses.index`)">All courses</AppButton>
            </template>
        </PageHeader>
        <div class="mb-5 flex flex-wrap gap-2">
            <AppBadge class="capitalize">{{ course.status }}</AppBadge>
            <AppBadge v-if="course.access_type === 'paid'" variant="accent">Paid · {{ course.currency }} {{ course.price }}</AppBadge>
            <AppBadge v-else>Free</AppBadge>
            <AppBadge variant="neutral">{{ enrollmentsCount }} enrollments</AppBadge>
            <AppBadge v-if="course.certificate_enabled" variant="neutral">Certificate on completion</AppBadge>
        </div>

        <div class="grid gap-5 lg:grid-cols-[1fr_380px]">
            <div class="space-y-5">
                <section>
                    <h2 class="mb-3 text-xl">Lessons</h2>
                    <AppEmptyState v-if="!course.lessons.length" title="No lessons yet" description="Add a video (YouTube/Vimeo) or text lesson using the form." />
                    <AppCard v-else class="!p-0 overflow-hidden">
                        <ul class="divide-y divide-line">
                            <li v-for="l in course.lessons" :key="l.id" class="flex flex-wrap items-center gap-3 px-4 py-3">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-medium text-heading">{{ l.title_en }}</p>
                                    <p class="text-[13px] capitalize">{{ l.lesson_type }} · {{ l.status }}
                                        <span v-if="l.duration_minutes"> · {{ l.duration_minutes }} min</span>
                                        <span v-if="l.is_free_preview"> · free preview</span></p>
                                </div>
                                <AppButton size="sm" variant="outline" @click="edit(l)">Edit</AppButton>
                                <AppButton size="sm" variant="ghost" @click="destroy(l)">Delete</AppButton>
                            </li>
                        </ul>
                    </AppCard>
                </section>
                <AppCard>
                    <h3>Enroll a student</h3>
                    <p class="mt-1 text-sm">Enroll an existing student account by email (works for paid courses too).</p>
                    <form class="mt-3 flex flex-wrap gap-2" @submit.prevent="enroll">
                        <div class="min-w-56 flex-1">
                            <AppInput v-model="enrollForm.email" type="email" label="Student email" required :error="enrollForm.errors.email" />
                        </div>
                        <div class="flex items-end"><AppButton type="submit" :loading="enrollForm.processing">Enroll</AppButton></div>
                    </form>
                </AppCard>
            </div>

            <AppCard class="h-fit">
                <h2 class="mb-4 text-lg">{{ editingId ? 'Edit lesson' : 'Add lesson' }}</h2>
                <form class="space-y-4" @submit.prevent="submit">
                    <AppInput v-model="form.title_en" label="Title (English)" required :error="form.errors.title_en" />
                    <AppInput v-model="form.title_ne" label="Title (Nepali)" required :error="form.errors.title_ne" />
                    <AppSelect v-model="form.lesson_type" label="Lesson type"
                        :options="[{ value: 'video', label: 'Video' }, { value: 'text', label: 'Text' }]" />
                    <AppInput v-if="form.lesson_type === 'video'" v-model="form.video_url" label="Video URL (YouTube or Vimeo)"
                        placeholder="https://www.youtube.com/watch?v=…" :error="form.errors.video_url" />
                    <template v-if="form.lesson_type === 'text'">
                        <AppTextarea v-model="form.body_en" label="Lesson text (English)" />
                        <AppTextarea v-model="form.body_ne" label="Lesson text (Nepali)" />
                    </template>
                    <AppTextarea v-model="form.description_en" label="Description (English)" />
                    <AppTextarea v-model="form.description_ne" label="Description (Nepali)" />
                    <div class="grid grid-cols-2 gap-3">
                        <AppInput v-model="form.duration_minutes" type="number" label="Duration (min)" />
                        <AppInput v-model="form.sort_order" type="number" label="Sort order" />
                    </div>
                    <AppSelect v-model="form.status" label="Status"
                        :options="[{ value: 'published', label: 'Published' }, { value: 'draft', label: 'Draft' }]" />
                    <label class="flex min-h-[44px] items-center gap-2 text-sm font-medium text-heading">
                        <input v-model="form.is_free_preview" type="checkbox" class="h-5 w-5 accent-[var(--primary)]" />
                        Free preview (no enrollment needed)
                    </label>
                    <div class="flex gap-2">
                        <AppButton type="submit" :loading="form.processing">{{ editingId ? 'Save lesson' : 'Add lesson' }}</AppButton>
                        <AppButton v-if="editingId" variant="outline" @click="cancelEdit">Cancel</AppButton>
                    </div>
                </form>
            </AppCard>
        </div>
    </Layout>
</template>
