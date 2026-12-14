<script setup>
import { inject, reactive, ref } from 'vue';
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
const props = defineProps({ portal: String, liveClasses: Object, courses: Array });
const route = inject('route');
const Layout = props.portal === 'admin' ? AdminLayout : TeacherLayout;
const editing = ref(null);
const recordings = reactive({});
const form = useForm({ course_id: props.courses[0]?.id ?? '', title_en: '', title_ne: '',
    description_en: '', description_ne: '', starts_at: '', ends_at: '', meeting_url: '', recording_url: '' });
function startEdit(c) {
    editing.value = c.id;
    Object.assign(form, { course_id: c.course_id, title_en: c.title_en, title_ne: c.title_ne ?? '',
        description_en: c.description_en ?? '', description_ne: c.description_ne ?? '',
        starts_at: c.starts_at?.slice(0, 16) ?? '', ends_at: c.ends_at?.slice(0, 16) ?? '',
        meeting_url: c.meeting_url ?? '', recording_url: c.recording_url ?? '' });
}
function cancel() { editing.value = null; form.reset(); }
function submit() {
    const opts = { preserveScroll: true, onSuccess: () => cancel() };
    if (editing.value) form.patch(route(`${props.portal}.live-classes.update`, editing.value), opts);
    else form.post(route(`${props.portal}.live-classes.store`), opts);
}
function transition(c, action) {
    router.post(route(`${props.portal}.live-classes.transition`, c.id),
        { action, recording_url: recordings[c.id] || undefined }, { preserveScroll: true });
}
function destroy(c) {
    if (confirm(`Delete live class "${c.title_en}"?`))
        router.delete(route(`${props.portal}.live-classes.destroy`, c.id), { preserveScroll: true });
}
</script>
<template>
    <Head title="Live classes" />
    <component :is="Layout">
        <PageHeader title="Live classes" subtitle="Meeting links are encrypted and only shared through the enrolled-student join endpoint." />
        <div class="grid gap-5 lg:grid-cols-[380px_1fr]">
            <AppCard class="h-fit">
                <h2 class="mb-4 text-lg">{{ editing ? 'Edit live class' : 'Schedule live class' }}</h2>
                <form class="space-y-4" @submit.prevent="submit">
                    <AppSelect v-model="form.course_id" label="Course" required
                        :options="courses.map(c => ({ value: c.id, label: c.title_en }))" :error="form.errors.course_id" />
                    <AppInput v-model="form.title_en" label="Title (English)" required :error="form.errors.title_en" />
                    <AppInput v-model="form.title_ne" label="Title (Nepali)" required :error="form.errors.title_ne" />
                    <AppTextarea v-model="form.description_en" label="Description (English)" />
                    <AppTextarea v-model="form.description_ne" label="Description (Nepali)" />
                    <AppInput v-model="form.starts_at" type="datetime-local" label="Starts at" required :error="form.errors.starts_at" />
                    <AppInput v-model="form.ends_at" type="datetime-local" label="Ends at" required :error="form.errors.ends_at" />
                    <AppInput v-model="form.meeting_url" label="Meeting URL (private)" required :error="form.errors.meeting_url" />
                    <AppInput v-if="editing" v-model="form.recording_url" label="Recording URL" />
                    <div class="flex gap-2">
                        <AppButton type="submit" :loading="form.processing">{{ editing ? 'Save' : 'Schedule' }}</AppButton>
                        <AppButton v-if="editing" type="button" variant="outline" @click="cancel">Cancel</AppButton>
                    </div>
                </form>
            </AppCard>
            <section>
                <AppEmptyState v-if="!liveClasses.data.length" title="No live classes yet" />
                <div v-else class="space-y-4">
                    <AppCard v-for="c in liveClasses.data" :key="c.id">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="font-semibold text-heading">{{ c.title_en }}</p>
                                <p class="text-sm">{{ c.course?.title_en }} · host {{ c.host?.name }}</p>
                                <p class="text-sm">{{ new Date(c.starts_at).toLocaleString() }} – {{ new Date(c.ends_at).toLocaleString() }}</p>
                            </div>
                            <AppBadge class="capitalize">{{ c.status }}</AppBadge>
                        </div>
                        <div class="mt-4 flex flex-wrap items-end gap-2">
                            <AppButton v-if="c.status === 'scheduled'" size="sm" @click="transition(c, 'start')">Start</AppButton>
                            <template v-if="['scheduled','live'].includes(c.status)">
                                <div class="min-w-[220px] flex-1">
                                    <AppInput v-model="recordings[c.id]" label="Recording URL (on complete)" /></div>
                                <AppButton size="sm" variant="outline" @click="transition(c, 'complete')">Complete</AppButton>
                                <AppButton size="sm" variant="outline" @click="transition(c, 'cancel')">Cancel class</AppButton>
                            </template>
                            <AppButton size="sm" variant="outline" @click="startEdit(c)">Edit</AppButton>
                            <AppButton size="sm" variant="outline" @click="destroy(c)">Delete</AppButton>
                        </div>
                    </AppCard>
                </div>
                <AppPagination :links="liveClasses.links" class="mt-5" />
            </section>
        </div>
    </component>
</template>
