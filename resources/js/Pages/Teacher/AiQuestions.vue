<script setup>
import { computed, inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppIcon from '@/Components/AppIcon.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';

const props = defineProps({
    portal: { type: String, default: 'teacher' }, mode: String, modeLabel: String, disclaimer: String,
    subjects: { type: Array, default: () => [] }, topics: { type: Array, default: () => [] },
    drafts: { type: Array, default: null }, draftInput: { type: Object, default: null },
    explanationDrafts: { type: Array, default: () => [] },
    myQuestions: { type: Array, default: () => [] },
});
const route = inject('route');
const prefix = computed(() => props.portal === 'admin' ? 'admin' : 'teacher');
const form = useForm({ subject_id: '', topic_id: '', type: 'single_choice', difficulty: 'medium', count: 5, source_text: '' });
const selected = ref((props.drafts ?? []).map((_, i) => i));
const filteredTopics = computed(() => props.topics.filter(t => !form.subject_id || t.subject_id === Number(form.subject_id)));
function saveSelected() {
    const drafts = (props.drafts ?? []).filter((_, i) => selected.value.includes(i));
    router.post(route(`${prefix.value}.ai-questions.save`), { input: props.draftInput, drafts }, { preserveScroll: true });
}
function review(draft, action) {
    router.post(route(`${prefix.value}.explanation-drafts.review`, draft.id), { action }, { preserveScroll: true });
}
function stemOf(q) { return q.translations?.find(t => t.locale === 'en')?.stem ?? q.translations?.[0]?.stem ?? `Question #${q.id}`; }
</script>
<template>
    <Head title="AI draft questions" />
    <component :is="portal === 'admin' ? AdminLayout : TeacherLayout">
        <PageHeader title="AI draft question generation" :subtitle="modeLabel" />
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
            Generated questions are saved as <strong>drafts requiring human review</strong> and enter the normal
            review workflow. They are never auto-published and must not be presented as official government questions.
            {{ disclaimer }}
        </div>
        <AppCard class="mb-6">
            <form class="grid gap-3 md:grid-cols-3" @submit.prevent="form.post(route(`${prefix}.ai-questions.generate`), { preserveScroll: true })">
                <label class="text-sm">Subject
                    <select v-model="form.subject_id" required class="mt-1 w-full rounded-xl border border-line px-3 py-2.5">
                        <option value="">Select subject</option>
                        <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name_en }}</option>
                    </select></label>
                <label class="text-sm">Topic (optional)
                    <select v-model="form.topic_id" class="mt-1 w-full rounded-xl border border-line px-3 py-2.5">
                        <option value="">Any topic</option>
                        <option v-for="t in filteredTopics" :key="t.id" :value="t.id">{{ t.name_en }}</option>
                    </select></label>
                <label class="text-sm">Type
                    <select v-model="form.type" class="mt-1 w-full rounded-xl border border-line px-3 py-2.5">
                        <option value="single_choice">Single choice MCQ</option>
                        <option value="multiple_select">Multiple select</option>
                        <option value="true_false">True / false</option>
                    </select></label>
                <label class="text-sm">Difficulty
                    <select v-model="form.difficulty" class="mt-1 w-full rounded-xl border border-line px-3 py-2.5">
                        <option v-for="d in ['easy','medium','hard','expert']" :key="d" :value="d" class="capitalize">{{ d }}</option>
                    </select></label>
                <label class="text-sm">Count
                    <input v-model.number="form.count" type="number" min="1" max="20" class="mt-1 w-full rounded-xl border border-line px-3 py-2.5" /></label>
                <div class="flex items-end"><AppButton type="submit" :loading="form.processing" class="w-full">Generate drafts</AppButton></div>
                <label class="text-sm md:col-span-3">Source text {{ mode === 'basic' ? '(required in basic mode — cloze drafts)' : '(optional)' }}
                    <textarea v-model="form.source_text" rows="5" class="mt-1 w-full rounded-xl border border-line px-4 py-3"
                        placeholder="Paste syllabus/notes text to base questions on…" /></label>
            </form>
        </AppCard>

        <AppCard v-if="drafts?.length" class="mb-6">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-xl">Preview — select drafts to save</h2>
                <AppButton :disabled="!selected.length" @click="saveSelected">Save {{ selected.length }} as draft (review required)</AppButton>
            </div>
            <div class="space-y-4">
                <label v-for="(d, i) in drafts" :key="i" class="block rounded-xl bg-surface p-4 text-sm">
                    <span class="flex items-start gap-3">
                        <input v-model="selected" type="checkbox" :value="i" class="mt-1" />
                        <span class="min-w-0">
                            <span class="font-medium text-heading">{{ d.stem_en }}</span>
                            <AppBadge variant="accent" class="ml-2">AI draft</AppBadge>
                            <AppBadge v-if="d.duplicate_warning" variant="secondary" class="ml-1">{{ d.duplicate_warning }}</AppBadge>
                            <span v-if="d.stem_ne" class="mt-1 block text-body">{{ d.stem_ne }}</span>
                            <span class="mt-2 block space-y-1">
                                <span v-for="(o, oi) in d.options" :key="oi" class="block" :class="o.is_correct ? 'font-semibold text-green-700' : ''">
                                    {{ String.fromCharCode(65 + oi) }}. {{ o.text_en }}<AppIcon v-if="o.is_correct" name="check" class="ml-1 inline h-4 w-4 align-[-2px] text-primary" /></span>
                            </span>
                            <span v-if="d.explanation_en" class="mt-2 block text-body">Explanation: {{ d.explanation_en }}</span>
                        </span>
                    </span>
                </label>
            </div>
        </AppCard>

        <div class="grid gap-5 lg:grid-cols-2">
            <AppCard>
                <h2 class="mb-3 text-xl">Explanation drafts pending review</h2>
                <p v-if="!explanationDrafts.length" class="text-sm">No pending explanation drafts. Generate one from a question you own or review.</p>
                <div v-for="d in explanationDrafts" :key="d.id" class="mb-4 rounded-xl bg-surface p-4 text-sm">
                    <p class="font-medium text-heading">{{ stemOf(d.question ?? {}) }}</p>
                    <p class="mt-2 whitespace-pre-wrap">{{ d.explanation_en }}</p>
                    <p class="mt-1 text-xs text-body">Source: {{ d.source }} · by {{ d.creator?.name }}</p>
                    <div class="mt-3 flex gap-2">
                        <AppButton size="sm" @click="review(d, 'approve')">Approve &amp; apply</AppButton>
                        <AppButton size="sm" variant="outline" @click="review(d, 'reject')">Reject</AppButton>
                    </div>
                </div>
            </AppCard>
            <AppCard>
                <h2 class="mb-3 text-xl">My recent questions</h2>
                <ul class="space-y-2 text-sm">
                    <li v-for="q in myQuestions" :key="q.id" class="flex flex-wrap items-center gap-2">
                        <span class="min-w-0 flex-1 truncate">{{ stemOf(q) }}</span>
                        <AppBadge v-if="q.source === 'ai_generated'" variant="accent">AI-generated</AppBadge>
                        <AppBadge v-if="q.ai_review_required" variant="secondary">Review required</AppBadge>
                        <AppBadge variant="neutral" class="capitalize">{{ q.status.replaceAll('_', ' ') }}</AppBadge>
                        <button class="font-semibold text-primary"
                            @click="router.post(route(`${prefix}.questions.explanation-draft`, q.id), {}, { preserveScroll: true })">
                            Draft explanation</button>
                    </li>
                    <li v-if="!myQuestions.length" class="text-body">No questions yet.</li>
                </ul>
            </AppCard>
        </div>
    </component>
</template>
