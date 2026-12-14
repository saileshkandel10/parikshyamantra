<script setup>
import { inject, reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppInput from '@/Components/AppInput.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
const props = defineProps({ portal: String, assignment: Object, submissions: Object });
const route = inject('route');
const Layout = props.portal === 'admin' ? AdminLayout : TeacherLayout;
const drafts = reactive({});
for (const s of props.submissions.data)
    drafts[s.id] = { marks: s.marks ?? '', feedback: s.feedback ?? '' };
function grade(s, decision) {
    router.post(route(`${props.portal}.assignment-submissions.grade`, s.id),
        { return_only: decision === 'return', marks: drafts[s.id].marks || 0, feedback: drafts[s.id].feedback },
        { preserveScroll: true });
}
</script>
<template>
    <Head title="Grade submissions" />
    <component :is="Layout">
        <p class="mb-2 text-sm"><Link :href="route(`${portal}.assignments.index`)" class="font-semibold text-primary">← Assignments</Link></p>
        <PageHeader :title="assignment.title_en"
            :subtitle="`${assignment.course?.title_en ?? ''} · max ${assignment.max_marks} marks`" />
        <AppEmptyState v-if="!submissions.data.length" title="No submissions yet" />
        <div v-else class="space-y-4">
            <AppCard v-for="s in submissions.data" :key="s.id">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-semibold text-heading">{{ s.user?.name }}</p>
                        <p class="text-sm">{{ s.user?.email }} · {{ new Date(s.submitted_at).toLocaleString() }}</p>
                    </div>
                    <AppBadge class="capitalize">{{ s.status }}</AppBadge>
                </div>
                <p v-if="s.text" class="mt-3 whitespace-pre-line rounded-xl bg-surface p-4 text-sm">{{ s.text }}</p>
                <p v-if="s.has_file" class="mt-3">
                    <a :href="route(`${portal}.assignment-submissions.file`, s.id)"
                        class="font-semibold text-primary">Download submitted file</a></p>
                <div class="mt-4 grid gap-3 md:grid-cols-[160px_1fr_auto] md:items-end">
                    <AppInput v-model="drafts[s.id].marks" type="number" step="any" label="Marks" />
                    <AppTextarea v-model="drafts[s.id].feedback" label="Feedback" />
                    <div class="flex gap-2">
                        <AppButton size="sm" @click="grade(s, 'grade')">Save grade</AppButton>
                        <AppButton size="sm" variant="outline" @click="grade(s, 'return')">Return</AppButton>
                    </div>
                </div>
            </AppCard>
        </div>
        <AppPagination :links="submissions.links" class="mt-5" />
    </component>
</template>
