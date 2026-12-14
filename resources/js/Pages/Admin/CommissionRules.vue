<script setup>
import { inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppInput from '@/Components/AppInput.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
const props = defineProps({ rules: Object, courses: Array, canManage: Boolean });
const route = inject('route');
const editing = ref(null);
const form = useForm({ scope: 'platform', course_id: '', teacher_email: '',
    platform_share_percent: 30, assistant_share_percent: '', effective_from: '', effective_to: '',
    is_active: true, notes: '' });
function startEdit(r) {
    editing.value = r.id;
    Object.assign(form, { scope: r.scope, course_id: r.course_id ?? '', teacher_email: r.teacher?.email ?? '',
        platform_share_percent: r.platform_share_percent,
        assistant_share_percent: r.assistant_share_percent ?? '',
        effective_from: r.effective_from ?? '', effective_to: r.effective_to ?? '',
        is_active: r.is_active, notes: r.notes ?? '' });
}
function cancel() { editing.value = null; form.reset(); }
function submit() {
    const opts = { preserveScroll: true, onSuccess: () => cancel() };
    if (editing.value) form.patch(route('admin.commission-rules.update', editing.value), opts);
    else form.post(route('admin.commission-rules.store'), opts);
}
function destroy(r) {
    if (confirm('Delete this commission rule?'))
        router.delete(route('admin.commission-rules.destroy', r.id), { preserveScroll: true });
}
</script>
<template>
    <Head title="Commission rules" />
    <AdminLayout>
        <PageHeader title="Commission rules"
            subtitle="Priority: course-specific, then course-owner teacher, then platform default. Assistant % (if set) is taken from gross before the teacher pool." />
        <div class="grid gap-5 lg:grid-cols-[380px_1fr]">
            <AppCard v-if="canManage" class="h-fit">
                <h2 class="mb-4 text-lg">{{ editing ? 'Edit rule' : 'New rule' }}</h2>
                <form class="space-y-4" @submit.prevent="submit">
                    <AppSelect v-model="form.scope" label="Scope"
                        :options="[{value:'platform',label:'Platform default'},{value:'course',label:'Course-specific'},{value:'teacher',label:'Teacher-specific'}]" />
                    <AppSelect v-if="form.scope === 'course'" v-model="form.course_id" label="Course" required
                        :options="courses.map(c => ({ value: c.id, label: c.title_en }))" :error="form.errors.course_id" />
                    <AppInput v-if="form.scope === 'teacher'" v-model="form.teacher_email" type="email"
                        label="Teacher email" required :error="form.errors.teacher_email" />
                    <div class="grid grid-cols-2 gap-3">
                        <AppInput v-model="form.platform_share_percent" type="number" step="any" label="Platform %" required :error="form.errors.platform_share_percent" />
                        <AppInput v-model="form.assistant_share_percent" type="number" step="any" label="Assistant % of gross" :error="form.errors.assistant_share_percent" />
                        <AppInput v-model="form.effective_from" type="date" label="Effective from" />
                        <AppInput v-model="form.effective_to" type="date" label="Effective to" />
                    </div>
                    <AppTextarea v-model="form.notes" label="Notes" />
                    <label class="flex items-center gap-2 text-sm font-medium text-heading">
                        <input v-model="form.is_active" type="checkbox" class="h-5 w-5" /> Active</label>
                    <div class="flex gap-2">
                        <AppButton type="submit" :loading="form.processing">{{ editing ? 'Save' : 'Create' }}</AppButton>
                        <AppButton v-if="editing" type="button" variant="outline" @click="cancel">Cancel</AppButton>
                    </div>
                </form>
            </AppCard>
            <section>
                <AppEmptyState v-if="!rules.data.length" title="No commission rules" />
                <div v-else class="space-y-4">
                    <AppCard v-for="r in rules.data" :key="r.id">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="font-semibold capitalize text-heading">{{ r.scope }} rule
                                    <span v-if="r.course" class="font-normal">· {{ r.course.title_en }}</span>
                                    <span v-if="r.teacher" class="font-normal">· {{ r.teacher.name }}</span></p>
                                <p class="text-sm">Platform {{ r.platform_share_percent }}%
                                    <span v-if="r.assistant_share_percent !== null"> · assistant pool {{ r.assistant_share_percent }}% of gross</span>
                                    <span v-if="r.effective_from"> · from {{ r.effective_from }}</span>
                                    <span v-if="r.effective_to"> · to {{ r.effective_to }}</span></p>
                                <p v-if="r.notes" class="text-sm">{{ r.notes }}</p>
                            </div>
                            <AppBadge :variant="r.is_active ? 'success' : 'neutral'">{{ r.is_active ? 'Active' : 'Inactive' }}</AppBadge>
                        </div>
                        <div v-if="canManage" class="mt-4 flex gap-2">
                            <AppButton size="sm" variant="outline" @click="startEdit(r)">Edit</AppButton>
                            <AppButton size="sm" variant="outline" @click="destroy(r)">Delete</AppButton>
                        </div>
                    </AppCard>
                </div>
                <AppPagination :links="rules.links" class="mt-5" />
            </section>
        </div>
    </AdminLayout>
</template>
