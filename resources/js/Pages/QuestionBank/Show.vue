<script setup>
import { computed, inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppIcon from '@/Components/AppIcon.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppAlert from '@/Components/AppAlert.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    portal: { type: String, required: true },
    question: { type: Object, required: true },
    versions: { type: Array, default: () => [] },
    reviews: { type: Array, default: () => [] },
    comments: { type: Array, default: () => [] },
    reviewers: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
});
const route = inject('route');
const Layout = computed(() => (props.portal === 'teacher' ? TeacherLayout : AdminLayout));
const lang = ref('bilingual'); // en | ne | bilingual
const confirmDelete = ref(false);
const selectedVersion = ref(null);

const reviewForm = useForm({ action: 'approve', comment: '' });
const assignForm = useForm({ reviewer_id: '' });
const commentForm = useForm({ body: '' });

const typeLabels = {
    single_choice: 'Single-choice MCQ', multiple_select: 'Multiple-select MCQ',
    true_false: 'True / False', matching: 'Matching', numerical: 'Numerical',
};
function transition(action) {
    reviewForm.action = action;
    reviewForm.post(route(`${props.portal}.questions.transition`, props.question.id), { preserveScroll: true });
}
function submitOnly() {
    router.post(route(`${props.portal}.questions.transition`, props.question.id),
        { action: 'submit' }, { preserveScroll: true });
}
function destroy() {
    router.delete(route(`${props.portal}.questions.destroy`, props.question.id));
}
const showEn = computed(() => lang.value !== 'ne');
const showNe = computed(() => lang.value !== 'en');
</script>

<template>
    <Head title="Question detail" />
    <component :is="Layout">
        <PageHeader :title="typeLabels[question.type]" :subtitle="`${question.subject?.name_en ?? ''} · ${question.difficulty} · ${question.marks} marks${Number(question.negative_marks) > 0 ? ` (−${question.negative_marks})` : ''} · v${question.current_version}`">
            <template #actions>
                <AppBadge :variant="question.status === 'published' ? 'success' : 'primary'">{{ question.status.replaceAll('_', ' ') }}</AppBadge>
                <AppButton v-if="can.update" variant="outline" :href="route(`${portal}.questions.edit`, question.id)">Edit</AppButton>
                <AppButton v-if="can.submit" @click="submitOnly">Submit for review</AppButton>
                <AppButton v-if="can.delete" variant="accent" @click="confirmDelete = true">Delete</AppButton>
                <AppButton variant="ghost" :href="route(`${portal}.questions.index`)">Back</AppButton>
            </template>
        </PageHeader>

        <AppAlert v-if="question.has_unpublished_changes" variant="warning" class="mb-5">
            Unpublished changes exist. The published version snapshot below remains the exact content preserved for historical attempts.
        </AppAlert>

        <div class="grid gap-5 lg:grid-cols-3">
            <div class="grid gap-5 lg:col-span-2">
                <AppCard>
                    <template #header>
                        <div class="flex flex-wrap gap-2">
                            <AppButton size="sm" :variant="lang === 'en' ? 'primary' : 'outline'" @click="lang = 'en'">English</AppButton>
                            <AppButton size="sm" :variant="lang === 'ne' ? 'primary' : 'outline'" @click="lang = 'ne'">नेपाली</AppButton>
                            <AppButton size="sm" :variant="lang === 'bilingual' ? 'primary' : 'outline'" @click="lang = 'bilingual'">Bilingual</AppButton>
                        </div>
                    </template>

                    <div v-if="question.passage" class="mb-5 rounded-2xl bg-surface p-4">
                        <h4 v-if="showEn">{{ question.passage.title_en }}</h4>
                        <h4 v-if="showNe">{{ question.passage.title_ne }}</h4>
                        <p v-if="showEn" class="mt-2 whitespace-pre-line text-sm">{{ question.passage.body_en }}</p>
                        <p v-if="showNe" class="mt-2 whitespace-pre-line text-sm">{{ question.passage.body_ne }}</p>
                    </div>

                    <p v-if="showEn" class="text-base font-semibold text-heading">{{ question.translations.en?.stem }}</p>
                    <p v-if="showNe" class="mt-2 text-base font-semibold text-heading">{{ question.translations.ne?.stem }}</p>

                    <div v-if="question.images?.length" class="mt-4 grid gap-3 sm:grid-cols-2">
                        <img v-for="image in question.images" :key="image.id" :src="image.url"
                            :alt="image.alt_en || image.alt_ne || 'Question image'" class="max-h-64 w-full rounded-2xl border border-line object-contain" />
                    </div>

                    <ol v-if="question.options?.length" class="mt-5 grid gap-2">
                        <li v-for="(option, i) in question.options" :key="option.id"
                            class="rounded-xl border px-4 py-3"
                            :class="option.is_correct ? 'border-primary bg-primary-light/25' : 'border-line'">
                            <span class="font-bold">{{ String.fromCharCode(65 + i) }}.</span>
                            <span v-if="showEn"> {{ option.translations.en }}</span>
                            <span v-if="showNe" class="text-body"> {{ option.translations.ne }}</span>
                            <span v-if="option.is_correct" class="ml-2 font-semibold text-primary"><AppIcon name="check" class="mr-0.5 inline h-4 w-4 align-[-2px]" />correct</span>
                            <img v-if="option.image_url" :src="option.image_url" alt="Option image" class="mt-2 max-h-32 rounded-xl object-contain" />
                        </li>
                    </ol>

                    <div v-if="question.type === 'matching'" class="mt-5">
                        <div v-if="question.match_pairs" class="grid gap-2">
                            <div v-for="pair in question.match_pairs" :key="pair.id" class="grid gap-2 rounded-xl border border-primary bg-primary-light/20 px-4 py-3 sm:grid-cols-2">
                                <span>{{ showEn ? pair.left_en : '' }} {{ showNe ? pair.left_ne : '' }}</span>
                                <span class="font-semibold text-heading">→ {{ showEn ? pair.right_en : '' }} {{ showNe ? pair.right_ne : '' }}</span>
                            </div>
                        </div>
                        <div v-else class="grid gap-4 sm:grid-cols-2">
                            <ul class="grid gap-2"><li v-for="(l, i) in question.match_lefts" :key="i" class="rounded-xl border border-line px-4 py-3">{{ l.left_en }} {{ l.left_ne }}</li></ul>
                            <ul class="grid gap-2"><li v-for="(r, i) in question.match_rights" :key="i" class="rounded-xl border border-line px-4 py-3">{{ r.right_en }} {{ r.right_ne }}</li></ul>
                        </div>
                    </div>

                    <div v-if="question.can_view_answer_key" class="mt-5 rounded-2xl border border-primary-light bg-primary-light/20 p-4">
                        <h4>Answer key (restricted)</h4>
                        <p v-if="question.type === 'numerical'" class="mt-1 text-sm">
                            Answer: <strong class="text-heading">{{ question.numeric_answer }}</strong>
                            <span v-if="question.numeric_tolerance"> ± {{ question.numeric_tolerance }}</span>
                            {{ question.numeric_unit_en }} {{ question.numeric_unit_ne }}
                        </p>
                        <p v-if="showEn && question.translations.en?.explanation" class="mt-2 whitespace-pre-line text-sm">{{ question.translations.en.explanation }}</p>
                        <p v-if="showNe && question.translations.ne?.explanation" class="mt-2 whitespace-pre-line text-sm">{{ question.translations.ne.explanation }}</p>
                    </div>
                    <p v-else class="mt-5 text-sm">Answer key is hidden for your role.</p>

                    <dl class="mt-5 grid gap-2 text-sm sm:grid-cols-2">
                        <div><dt class="font-medium">Owner</dt><dd class="text-heading">{{ question.owner?.name }}</dd></div>
                        <div><dt class="font-medium">Visibility</dt><dd class="capitalize text-heading">{{ question.visibility }}</dd></div>
                        <div v-if="question.tags?.length"><dt class="font-medium">Tags</dt><dd class="text-heading">{{ question.tags.join(', ') }}</dd></div>
                        <div v-if="question.source_title"><dt class="font-medium">Source</dt>
                            <dd class="text-heading">{{ question.source_title }}
                                <a v-if="question.source_url" :href="question.source_url" target="_blank" rel="noopener" class="text-primary underline">link</a>
                            </dd></div>
                    </dl>
                </AppCard>

                <AppCard>
                    <template #header><h3>Version history (immutable)</h3></template>
                    <ul class="grid gap-2">
                        <li v-for="version in versions" :key="version.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line px-4 py-3 text-sm">
                            <span><strong class="text-heading">v{{ version.version_number }}</strong>
                                <span v-if="version.is_published" class="ml-1"><AppBadge variant="success">published</AppBadge></span>
                                · {{ version.change_note || '—' }} · {{ version.created_by || '' }} · {{ version.created_at }}
                                · <code>{{ version.content_hash }}</code></span>
                            <AppButton v-if="version.snapshot" size="sm" variant="outline"
                                @click="selectedVersion = selectedVersion?.id === version.id ? null : version">
                                {{ selectedVersion?.id === version.id ? 'Hide snapshot' : 'View snapshot' }}
                            </AppButton>
                        </li>
                    </ul>
                    <pre v-if="selectedVersion" class="mt-4 max-h-96 overflow-auto rounded-2xl bg-surface p-4 text-[12px]">{{ JSON.stringify(selectedVersion.snapshot, null, 2) }}</pre>
                </AppCard>
            </div>

            <div class="grid content-start gap-5">
                <AppCard v-if="can.review || can.publish">
                    <template #header><h3>Academic review</h3></template>
                    <p class="mb-3 text-sm">Draft → Submitted → Under Review → Approved → Published</p>
                    <AppTextarea v-model="reviewForm.comment" label="Review comment" :rows="3"
                        hint="Required when rejecting or requesting correction." :error="reviewForm.errors.comment" />
                    <div class="mt-4 flex flex-wrap gap-2">
                        <AppButton v-if="can.review && question.status === 'submitted'" variant="outline" @click="transition('start_review')">Start review</AppButton>
                        <AppButton v-if="can.review && ['submitted', 'under_review'].includes(question.status)" @click="transition('approve')">Approve</AppButton>
                        <AppButton v-if="can.review && ['submitted', 'under_review'].includes(question.status)" variant="outline" @click="transition('request_correction')">Request correction</AppButton>
                        <AppButton v-if="can.review && ['submitted', 'under_review'].includes(question.status)" variant="accent" @click="transition('reject')">Reject</AppButton>
                        <AppButton v-if="can.publish" @click="transition('publish')">Publish</AppButton>
                    </div>
                </AppCard>

                <AppCard v-if="can.assign_reviewer">
                    <template #header><h3>Assign reviewer</h3></template>
                    <form class="grid gap-3" @submit.prevent="assignForm.post(route(`${portal}.questions.assign-reviewer`, question.id), { preserveScroll: true })">
                        <AppSelect v-model="assignForm.reviewer_id" label="Reviewer / manager" required
                            :options="[{ value: '', label: 'Select reviewer' }, ...reviewers.map((r) => ({ value: r.id, label: `${r.name} (${r.email})` }))]"
                            :error="assignForm.errors.reviewer_id" />
                        <AppButton type="submit" :loading="assignForm.processing">Assign</AppButton>
                    </form>
                </AppCard>

                <AppCard>
                    <template #header><h3>Reviews</h3></template>
                    <p v-if="reviews.length === 0" class="text-sm">No reviews yet.</p>
                    <ul v-else class="grid gap-3 text-sm">
                        <li v-for="review in reviews" :key="review.id" class="rounded-xl border border-line px-4 py-3">
                            <strong class="text-heading">{{ review.reviewer }}</strong>
                            <AppBadge class="ml-2" variant="neutral">{{ review.status.replaceAll('_', ' ') }}</AppBadge>
                            <p v-if="review.comment" class="mt-1">{{ review.comment }}</p>
                            <p class="text-[12px]">{{ review.reviewed_at || review.created_at }}</p>
                        </li>
                    </ul>
                </AppCard>

                <AppCard>
                    <template #header><h3>Review comments</h3></template>
                    <ul v-if="comments.length" class="mb-4 grid gap-3 text-sm">
                        <li v-for="comment in comments" :key="comment.id" class="rounded-xl bg-surface px-4 py-3">
                            <strong class="text-heading">{{ comment.user }}</strong>
                            <span class="text-[12px]"> · {{ comment.created_at }}</span>
                            <p class="mt-1 whitespace-pre-line">{{ comment.body }}</p>
                        </li>
                    </ul>
                    <p v-else class="mb-4 text-sm">No comments yet.</p>
                    <form v-if="can.comment" class="grid gap-3"
                        @submit.prevent="commentForm.post(route(`${portal}.questions.comments.store`, question.id), { preserveScroll: true, onSuccess: () => commentForm.reset() })">
                        <AppTextarea v-model="commentForm.body" label="Add comment" :rows="3" required />
                        <AppButton type="submit" :loading="commentForm.processing">Add comment</AppButton>
                    </form>
                </AppCard>
            </div>
        </div>

        <ConfirmModal v-model="confirmDelete" title="Delete this question?"
            message="It will move to trash. Version history snapshots are preserved."
            confirm-label="Delete" danger @confirm="destroy" />
    </component>
</template>
