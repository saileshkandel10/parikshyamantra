<script setup>
import { computed, inject, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    portal: { type: String, required: true },
    questions: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    subjects: { type: Array, default: () => [] },
    tags: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
});
const route = inject('route');
const Layout = computed(() => (props.portal === 'teacher' ? TeacherLayout : AdminLayout));

const search = ref(props.filters.search ?? '');
const type = ref(props.filters.type ?? '');
const status = ref(props.filters.status ?? '');
const difficulty = ref(props.filters.difficulty ?? '');
const subjectId = ref(props.filters.subject_id ?? '');
const tag = ref(props.filters.tag ?? '');
const scope = ref(props.filters.scope ?? '');
const selected = ref([]);
const confirmDelete = ref(false);

const typeLabels = {
    single_choice: 'Single-choice MCQ', multiple_select: 'Multiple-select MCQ',
    true_false: 'True / False', matching: 'Matching', numerical: 'Numerical',
};
const statusVariant = {
    draft: 'neutral', submitted: 'secondary', under_review: 'secondary',
    approved: 'primary', published: 'success', rejected: 'accent', correction_requested: 'accent',
};

function applyFilters() {
    router.get(route(`${props.portal}.questions.index`), {
        search: search.value || undefined, type: type.value || undefined,
        status: status.value || undefined, difficulty: difficulty.value || undefined,
        subject_id: subjectId.value || undefined, tag: tag.value || undefined,
        scope: scope.value || undefined,
    }, { preserveState: true, preserveScroll: true });
}
function toggleAll(event) {
    selected.value = event.target.checked ? props.questions.data.map((q) => q.id) : [];
}
function bulk(action) {
    router.post(route(`${props.portal}.questions.bulk`), { action, ids: selected.value }, {
        preserveScroll: true, onSuccess: () => { selected.value = []; confirmDelete.value = false; },
    });
}
function exportSelected(format) {
    const params = new URLSearchParams({ format });
    if (selected.value.length) params.set('ids', selected.value.join(','));
    if (status.value) params.set('status', status.value);
    if (type.value) params.set('type', type.value);
    window.location.href = `${route(`${props.portal}.questions.export`)}?${params}`;
}
</script>

<template>
    <Head title="Question Bank" />
    <component :is="Layout">
        <PageHeader title="Question Bank" :subtitle="`${questions.total} question(s) — answer keys are never shown to unauthorized users.`">
            <template #actions>
                <AppButton v-if="can.import" variant="outline" :href="route(`${portal}.questions.import`)">Import</AppButton>
                <AppButton v-if="can.export" variant="outline" @click="exportSelected('csv')">Export CSV</AppButton>
                <AppButton v-if="can.export" variant="outline" @click="exportSelected('json')">Export JSON</AppButton>
                <AppButton v-if="can.create" :href="route(`${portal}.questions.create`)">New question</AppButton>
            </template>
        </PageHeader>

        <AppCard class="mb-5">
            <form class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" @submit.prevent="applyFilters">
                <AppInput v-model="search" label="Search" placeholder="Stem (EN/NE) or code" />
                <AppSelect v-model="type" label="Type" :options="[{ value: '', label: 'All types' }, ...Object.entries(typeLabels).map(([value, label]) => ({ value, label }))]" />
                <AppSelect v-model="status" label="Status" :options="[{ value: '', label: 'All statuses' }, ...Object.keys(statusVariant).map((s) => ({ value: s, label: s.replaceAll('_', ' ') }))]" />
                <AppSelect v-model="difficulty" label="Difficulty" :options="[{ value: '', label: 'All' }, 'easy', 'medium', 'hard', 'expert']" />
                <AppSelect v-model="subjectId" label="Subject" :options="[{ value: '', label: 'All subjects' }, ...subjects.map((s) => ({ value: s.id, label: `${s.name_en} / ${s.name_ne}` }))]" />
                <AppSelect v-model="tag" label="Tag" :options="[{ value: '', label: 'All tags' }, ...tags.map((t) => ({ value: t.slug, label: t.name_en }))]" />
                <AppSelect v-model="scope" label="Scope" :options="[{ value: '', label: 'Visible to me' }, { value: 'mine', label: 'My questions' }, { value: 'assigned', label: 'Assigned to me' }]" />
                <div class="flex items-end gap-2">
                    <AppButton type="submit">Filter</AppButton>
                    <AppButton variant="ghost" :href="route(`${portal}.questions.index`)">Reset</AppButton>
                </div>
            </form>
        </AppCard>

        <div v-if="selected.length" class="mb-4 flex flex-wrap items-center gap-2 rounded-2xl border border-primary-light bg-primary-light/25 px-4 py-3">
            <span class="text-sm font-semibold text-heading">{{ selected.length }} selected</span>
            <AppButton size="sm" variant="outline" @click="bulk('submit')">Submit for review</AppButton>
            <AppButton size="sm" variant="accent" @click="confirmDelete = true">Delete</AppButton>
            <AppButton v-if="can.export" size="sm" variant="outline" @click="exportSelected('csv')">Export selected</AppButton>
            <AppButton size="sm" variant="ghost" @click="selected = []">Clear</AppButton>
        </div>

        <AppCard :padded="false">
            <AppEmptyState v-if="questions.data.length === 0" title="No questions found"
                description="Create the first question or adjust the filters. No sample questions are seeded." />
            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[860px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-line bg-surface text-[12px] uppercase tracking-wide">
                            <th class="w-12 px-4 py-3.5"><input type="checkbox" class="h-5 w-5 accent-[#5A4BDA]" aria-label="Select all" @change="toggleAll" /></th>
                            <th class="px-4 py-3.5 font-bold">Question</th>
                            <th class="px-4 py-3.5 font-bold">Type</th>
                            <th class="px-4 py-3.5 font-bold">Subject</th>
                            <th class="px-4 py-3.5 font-bold">Marks</th>
                            <th class="px-4 py-3.5 font-bold">Status</th>
                            <th class="px-4 py-3.5 font-bold">Owner</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="q in questions.data" :key="q.id">
                            <td class="px-4 py-3"><input v-model="selected" type="checkbox" :value="q.id" class="h-5 w-5 accent-[#5A4BDA]" :aria-label="`Select question ${q.id}`" /></td>
                            <td class="max-w-md px-4 py-3">
                                <Link :href="q.show_url" class="font-semibold text-heading hover:text-primary">{{ q.stem_en || q.stem_ne }}</Link>
                                <p v-if="q.stem_en && q.stem_ne" class="line-clamp-1 text-[13px]">{{ q.stem_ne }}</p>
                                <p class="text-[12px]">{{ q.code || q.uuid.slice(0, 8) }} · v{{ q.current_version }}<span v-if="q.has_unpublished_changes" class="font-semibold text-accent"> · unpublished changes</span></p>
                            </td>
                            <td class="px-4 py-3">{{ typeLabels[q.type] }}<br /><span class="capitalize text-[12px]">{{ q.difficulty }}</span></td>
                            <td class="px-4 py-3">{{ q.subject?.name_en }}<br /><span class="text-[12px]">{{ q.topic?.name_en }}</span></td>
                            <td class="px-4 py-3">{{ q.marks }}<span v-if="Number(q.negative_marks) > 0" class="text-accent"> (−{{ q.negative_marks }})</span></td>
                            <td class="px-4 py-3"><AppBadge :variant="statusVariant[q.status]">{{ q.status.replaceAll('_', ' ') }}</AppBadge></td>
                            <td class="px-4 py-3">{{ q.owner?.name }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </AppCard>
        <AppPagination class="mt-5" :links="questions.links" />

        <ConfirmModal v-model="confirmDelete" title="Delete selected questions?"
            message="Selected questions you may delete will move to trash. Published versions remain preserved in history."
            confirm-label="Delete" danger @confirm="bulk('delete')" />
    </component>
</template>
