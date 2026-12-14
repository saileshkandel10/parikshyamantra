<script setup>
import { computed, inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppIcon from '@/Components/AppIcon.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
import AppAlert from '@/Components/AppAlert.vue';
import AppModal from '@/Components/AppModal.vue';

const props = defineProps({
    portal: { type: String, required: true },
    question: { type: Object, default: null },
    lookups: { type: Object, required: true },
});
const route = inject('route');
const Layout = computed(() => (props.portal === 'teacher' ? TeacherLayout : AdminLayout));
const isEdit = computed(() => !!props.question);
const tab = ref('en'); // en | ne | preview
const duplicateWarning = ref(null);
const showPassageModal = ref(false);

const emptyOption = () => ({ is_correct: false, image_path: null, translations: { en: '', ne: '' } });
const emptyPair = () => ({ left_en: '', left_ne: '', right_en: '', right_ne: '' });

const form = useForm({
    type: props.question?.type ?? 'single_choice',
    code: props.question?.code ?? '',
    difficulty: props.question?.difficulty ?? 'medium',
    marks: props.question?.marks ?? 1,
    negative_marks: props.question?.negative_marks ?? 0,
    subject_id: props.question?.subject_id ?? '',
    topic_id: props.question?.topic_id ?? '',
    subtopic_id: props.question?.subtopic_id ?? '',
    syllabus_item_id: props.question?.syllabus_item_id ?? '',
    examination_id: props.question?.examination_id ?? '',
    examination_category_id: props.question?.examination_category_id ?? '',
    examination_reference_id: props.question?.examination_reference_id ?? '',
    passage_id: props.question?.passage_id ?? '',
    organization_id: props.question?.organization_id ?? '',
    visibility: props.question?.visibility ?? 'private',
    language_mode: props.question?.language_mode ?? 'bilingual',
    translations: {
        en: { stem: props.question?.translations?.en?.stem ?? '', explanation: props.question?.translations?.en?.explanation ?? '' },
        ne: { stem: props.question?.translations?.ne?.stem ?? '', explanation: props.question?.translations?.ne?.explanation ?? '' },
    },
    options: props.question?.options?.length
        ? props.question.options.map((o) => ({ is_correct: !!o.is_correct, image_path: o.image_path, translations: { en: o.translations.en ?? '', ne: o.translations.ne ?? '' } }))
        : [emptyOption(), emptyOption(), emptyOption(), emptyOption()],
    true_false_answer: props.question?.true_false_answer ?? true,
    match_pairs: props.question?.match_pairs?.length ? props.question.match_pairs : [emptyPair(), emptyPair()],
    numeric_answer: props.question?.numeric_answer ?? '',
    numeric_tolerance: props.question?.numeric_tolerance ?? '',
    numeric_unit_en: props.question?.numeric_unit_en ?? '',
    numeric_unit_ne: props.question?.numeric_unit_ne ?? '',
    source_title: props.question?.source_title ?? '',
    source_url: props.question?.source_url ?? '',
    source_year_bs: props.question?.source_year_bs ?? '',
    source_year_ad: props.question?.source_year_ad ?? '',
    tags: props.question?.tags ?? [],
    confirm_duplicate: false,
    change_note: '',
    images: [],
    option_images: {},
    existing_images: (props.question?.images ?? []).map((i) => ({ path: i.path, alt_en: i.alt_en ?? '', alt_ne: i.alt_ne ?? '', url: i.url })),
});

const tagInput = ref('');
const topics = computed(() => props.lookups.subjects.find((s) => s.id == form.subject_id)?.topics ?? []);
const subtopics = computed(() => topics.value.find((t) => t.id == form.topic_id)?.subtopics ?? []);
const syllabusItems = computed(() => props.lookups.syllabusItems.filter((i) => !form.subject_id || i.subject_id == form.subject_id));
const allCorrectWarning = computed(() =>
    form.type === 'multiple_select'
    && form.options.filter((o) => o.translations.en || o.translations.ne).length > 0
    && form.options.filter((o) => o.translations.en || o.translations.ne).every((o) => o.is_correct));

const passageForm = useForm({ title_en: '', title_ne: '', body_en: '', body_ne: '', source_title: '', source_url: '' });
function createPassage() {
    passageForm.post(route(`${props.portal}.passages.store`), {
        preserveScroll: true,
        onSuccess: () => { showPassageModal.value = false; router.reload({ only: ['lookups'] }); },
    });
}

async function checkDuplicates() {
    if (!form.subject_id) return;
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    const response = await fetch(route(`${props.portal}.questions.check-duplicates`), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, Accept: 'application/json' },
        body: JSON.stringify({
            subject_id: form.subject_id,
            stem_en: form.translations.en.stem,
            stem_ne: form.translations.ne.stem,
            exclude_id: props.question?.id ?? null,
        }),
    });
    if (response.ok) {
        const data = await response.json();
        duplicateWarning.value = (data.exact_count || data.similar_count) ? data : null;
    }
}

function submit() {
    const url = isEdit.value
        ? route(`${props.portal}.questions.update`, props.question.id)
        : route(`${props.portal}.questions.store`);
    form.post(url, { forceFormData: true, preserveScroll: true });
}
function addTag() {
    const name = tagInput.value.trim();
    if (name && !form.tags.includes(name)) form.tags.push(name);
    tagInput.value = '';
}
</script>

<template>
    <Head :title="isEdit ? 'Edit question' : 'New question'" />
    <component :is="Layout">
        <PageHeader :title="isEdit ? `Edit question (v${question.current_version})` : 'New question'"
            subtitle="Image-based and passage-based questions: attach images or a passage to any type. Every save creates an immutable version." />

        <AppAlert v-if="question?.has_unpublished_changes" variant="warning" class="mb-5">
            This question has unpublished changes. The last published version remains preserved for historical attempts.
        </AppAlert>
        <AppAlert v-if="Object.keys(form.errors).length" variant="error" class="mb-5">
            Please fix the highlighted fields. {{ form.errors.translations || '' }}
        </AppAlert>

        <form class="grid gap-5" @submit.prevent="submit">
            <AppCard>
                <template #header><h3>Classification</h3></template>
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <AppSelect v-model="form.type" label="Question type" required :options="[
                        { value: 'single_choice', label: 'Single-choice MCQ' },
                        { value: 'multiple_select', label: 'Multiple-select MCQ' },
                        { value: 'true_false', label: 'True / False' },
                        { value: 'matching', label: 'Matching' },
                        { value: 'numerical', label: 'Numerical' },
                    ]" :error="form.errors.type" />
                    <AppSelect v-model="form.language_mode" label="Language mode" required :options="[
                        { value: 'bilingual', label: 'Bilingual (EN + NE)' },
                        { value: 'en', label: 'English only' },
                        { value: 'ne', label: 'Nepali only' },
                    ]" />
                    <AppSelect v-model="form.difficulty" label="Difficulty" required :options="['easy', 'medium', 'hard', 'expert']" />
                    <AppInput v-model="form.marks" label="Marks" type="number" required :error="form.errors.marks" />
                    <AppInput v-model="form.negative_marks" label="Negative marks" type="number" />
                    <AppInput v-model="form.code" label="Code (optional)" :error="form.errors.code" />
                    <AppSelect v-model="form.subject_id" label="Subject" required
                        :options="[{ value: '', label: 'Select subject' }, ...lookups.subjects.map((s) => ({ value: s.id, label: `${s.name_en} / ${s.name_ne}` }))]"
                        :error="form.errors.subject_id" @update:model-value="form.topic_id = ''; form.subtopic_id = ''" />
                    <AppSelect v-model="form.topic_id" label="Topic"
                        :options="[{ value: '', label: 'No topic' }, ...topics.map((t) => ({ value: t.id, label: `${t.name_en} / ${t.name_ne}` }))]"
                        :error="form.errors.topic_id" @update:model-value="form.subtopic_id = ''" />
                    <AppSelect v-model="form.subtopic_id" label="Subtopic"
                        :options="[{ value: '', label: 'No subtopic' }, ...subtopics.map((t) => ({ value: t.id, label: `${t.name_en} / ${t.name_ne}` }))]"
                        :error="form.errors.subtopic_id" />
                    <AppSelect v-model="form.syllabus_item_id" label="Syllabus item"
                        :options="[{ value: '', label: 'None' }, ...syllabusItems.map((i) => ({ value: i.id, label: i.title_en }))]" />
                    <AppSelect v-model="form.examination_category_id" label="Examination category"
                        :options="[{ value: '', label: 'None' }, ...lookups.categories.map((c) => ({ value: c.id, label: `${c.name_en} / ${c.name_ne}` }))]" />
                    <AppSelect v-model="form.examination_id" label="Examination"
                        :options="[{ value: '', label: 'None' }, ...lookups.examinations.map((e) => ({ value: e.id, label: `${e.name_en} / ${e.name_ne}` }))]" />
                    <AppSelect v-model="form.visibility" label="Visibility" required :options="[
                        { value: 'private', label: 'Private (only me + reviewers)' },
                        { value: 'organization', label: 'Organization members' },
                        { value: 'platform', label: 'Platform (managers)' },
                    ]" />
                    <AppSelect v-if="form.visibility === 'organization'" v-model="form.organization_id" label="Organization" required
                        :options="[{ value: '', label: 'Select organization' }, ...lookups.organizations.map((o) => ({ value: o.id, label: o.name }))]"
                        :error="form.errors.organization_id" />
                </div>
            </AppCard>

            <AppCard>
                <template #header>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h3>Passage (optional)</h3>
                        <AppButton size="sm" variant="outline" @click="showPassageModal = true">New passage</AppButton>
                    </div>
                </template>
                <AppSelect v-model="form.passage_id" label="Attach passage"
                    :options="[{ value: '', label: 'No passage' }, ...lookups.passages.map((p) => ({ value: p.id, label: p.title_en || p.title_ne || `Passage #${p.id}` }))]" />
                <p v-if="form.passage_id" class="mt-3 whitespace-pre-line rounded-xl bg-surface p-4 text-sm">
                    {{ lookups.passages.find((p) => p.id == form.passage_id)?.body_en }}
                    <span class="mt-2 block">{{ lookups.passages.find((p) => p.id == form.passage_id)?.body_ne }}</span>
                </p>
            </AppCard>

            <AppCard>
                <template #header>
                    <div class="flex flex-wrap gap-2" role="tablist" aria-label="Language">
                        <AppButton size="sm" :variant="tab === 'en' ? 'primary' : 'outline'" @click="tab = 'en'">English</AppButton>
                        <AppButton size="sm" :variant="tab === 'ne' ? 'primary' : 'outline'" @click="tab = 'ne'">नेपाली</AppButton>
                        <AppButton size="sm" :variant="tab === 'preview' ? 'primary' : 'outline'" @click="tab = 'preview'">Bilingual preview</AppButton>
                    </div>
                </template>

                <div v-if="tab === 'en'" class="grid gap-4">
                    <AppTextarea v-model="form.translations.en.stem" label="Question stem (English)" :rows="4" @blur="checkDuplicates" />
                    <AppTextarea v-model="form.translations.en.explanation" label="Explanation (English) — answer key, restricted" :rows="3" />
                </div>
                <div v-else-if="tab === 'ne'" class="grid gap-4">
                    <AppTextarea v-model="form.translations.ne.stem" label="प्रश्न (नेपाली)" :rows="4" @blur="checkDuplicates" />
                    <AppTextarea v-model="form.translations.ne.explanation" label="व्याख्या (नेपाली) — उत्तर कुञ्जी" :rows="3" />
                </div>
                <div v-else class="grid gap-4">
                    <div class="rounded-xl bg-surface p-4"><p class="font-semibold text-heading">{{ form.translations.en.stem }}</p><p class="mt-2">{{ form.translations.ne.stem }}</p></div>
                    <ol v-if="['single_choice', 'multiple_select', 'true_false'].includes(form.type)" class="grid gap-2">
                        <li v-for="(option, i) in form.options.filter((o) => o.translations.en || o.translations.ne)" :key="i"
                            class="rounded-xl border border-line px-4 py-3" :class="option.is_correct ? 'border-primary bg-primary-light/25' : ''">
                            {{ String.fromCharCode(65 + i) }}. {{ option.translations.en }} <span class="text-body">/ {{ option.translations.ne }}</span>
                            <span v-if="option.is_correct" class="ml-2 font-semibold text-primary"><AppIcon name="check" class="mr-0.5 inline h-4 w-4 align-[-2px]" />correct</span>
                        </li>
                    </ol>
                </div>

                <AppAlert v-if="duplicateWarning" variant="warning" class="mt-4">
                    Possible duplicate: {{ duplicateWarning.exact_count }} identical, {{ duplicateWarning.similar_count }} similar question(s) in this subject.
                    <span v-for="(c, i) in [...duplicateWarning.exact, ...duplicateWarning.similar]" :key="i" class="block">
                        {{ c.stem_en || c.stem_ne || '(private question of another author)' }} — {{ Math.round(c.similarity * 100) }}% similar
                    </span>
                    <label class="mt-2 flex items-center gap-2 font-semibold">
                        <input v-model="form.confirm_duplicate" type="checkbox" class="h-5 w-5 accent-[#5A4BDA]" />
                        Save anyway (override is audit-logged)
                    </label>
                </AppAlert>
            </AppCard>

            <AppCard v-if="['single_choice', 'multiple_select'].includes(form.type)">
                <template #header><h3>Options &amp; answer key</h3></template>
                <AppAlert v-if="allCorrectWarning" variant="warning" class="mb-4">All options are marked correct — please double-check.</AppAlert>
                <p v-if="form.errors.options" class="mb-3 text-sm font-semibold text-red-600">{{ form.errors.options }}</p>
                <div class="grid gap-4">
                    <div v-for="(option, i) in form.options" :key="i" class="rounded-2xl border border-line p-4">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <span class="font-bold text-heading">Option {{ String.fromCharCode(65 + i) }}</span>
                            <div class="flex items-center gap-3">
                                <label class="flex min-h-[44px] items-center gap-2 text-sm font-semibold">
                                    <input v-model="option.is_correct" type="checkbox" class="h-5 w-5 accent-[#5A4BDA]"
                                        @change="form.type === 'single_choice' && option.is_correct && form.options.forEach((o, j) => { if (j !== i) o.is_correct = false; })" />
                                    Correct
                                </label>
                                <AppButton size="sm" variant="ghost" :disabled="form.options.length <= 2" @click="form.options.splice(i, 1)">Remove</AppButton>
                            </div>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <AppInput v-model="option.translations.en" label="English" />
                            <AppInput v-model="option.translations.ne" label="नेपाली" />
                        </div>
                        <label class="mt-3 block text-sm font-semibold text-heading">Option image (optional, private)
                            <input type="file" accept="image/*" class="mt-1 block w-full text-sm"
                                @change="form.option_images[i] = $event.target.files[0]" />
                        </label>
                    </div>
                </div>
                <AppButton class="mt-4" variant="outline" :disabled="form.options.length >= 10" @click="form.options.push(emptyOption())">Add option</AppButton>
            </AppCard>

            <AppCard v-else-if="form.type === 'true_false'">
                <template #header><h3>True / False answer</h3></template>
                <div class="flex flex-wrap gap-3">
                    <label class="flex min-h-[44px] items-center gap-2 rounded-xl border border-line px-4 font-semibold">
                        <input v-model="form.true_false_answer" type="radio" :value="true" class="h-5 w-5 accent-[#5A4BDA]" /> True / सत्य
                    </label>
                    <label class="flex min-h-[44px] items-center gap-2 rounded-xl border border-line px-4 font-semibold">
                        <input v-model="form.true_false_answer" type="radio" :value="false" class="h-5 w-5 accent-[#5A4BDA]" /> False / असत्य
                    </label>
                </div>
            </AppCard>

            <AppCard v-else-if="form.type === 'matching'">
                <template #header><h3>Matching pairs (pairing is the answer key)</h3></template>
                <p v-if="form.errors.match_pairs" class="mb-3 text-sm font-semibold text-red-600">{{ form.errors.match_pairs }}</p>
                <div class="grid gap-4">
                    <div v-for="(pair, i) in form.match_pairs" :key="i" class="rounded-2xl border border-line p-4">
                        <div class="mb-3 flex items-center justify-between">
                            <span class="font-bold text-heading">Pair {{ i + 1 }}</span>
                            <AppButton size="sm" variant="ghost" :disabled="form.match_pairs.length <= 2" @click="form.match_pairs.splice(i, 1)">Remove</AppButton>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <AppInput v-model="pair.left_en" label="Left (English)" />
                            <AppInput v-model="pair.right_en" label="Right (English)" />
                            <AppInput v-model="pair.left_ne" label="बायाँ (नेपाली)" />
                            <AppInput v-model="pair.right_ne" label="दायाँ (नेपाली)" />
                        </div>
                    </div>
                </div>
                <AppButton class="mt-4" variant="outline" @click="form.match_pairs.push(emptyPair())">Add pair</AppButton>
            </AppCard>

            <AppCard v-else-if="form.type === 'numerical'">
                <template #header><h3>Numerical answer key</h3></template>
                <div class="grid gap-4 sm:grid-cols-2">
                    <AppInput v-model="form.numeric_answer" label="Correct answer" type="number" required :error="form.errors.numeric_answer" />
                    <AppInput v-model="form.numeric_tolerance" label="Tolerance (±)" type="number" />
                    <AppInput v-model="form.numeric_unit_en" label="Unit (English)" />
                    <AppInput v-model="form.numeric_unit_ne" label="एकाइ (नेपाली)" />
                </div>
            </AppCard>

            <AppCard>
                <template #header><h3>Images, tags &amp; source</h3></template>
                <div v-if="form.existing_images.length" class="mb-4 grid gap-3 sm:grid-cols-3">
                    <div v-for="(image, i) in form.existing_images" :key="image.path" class="rounded-2xl border border-line p-3">
                        <img :src="image.url" :alt="image.alt_en || 'Question image'" class="max-h-40 w-full rounded-xl object-contain" />
                        <AppInput v-model="image.alt_en" label="Alt (English)" class="mt-2" />
                        <AppButton size="sm" variant="ghost" class="mt-2" @click="form.existing_images.splice(i, 1)">Remove image</AppButton>
                    </div>
                </div>
                <label class="block text-sm font-semibold text-heading">Add question images (private, max 5 MB each)
                    <input type="file" accept="image/*" multiple class="mt-1 block w-full text-sm"
                        @change="form.images = Array.from($event.target.files)" />
                </label>

                <div class="mt-5">
                    <label class="mb-1.5 block text-sm font-semibold text-heading" for="tag-input">Tags</label>
                    <div class="flex flex-wrap gap-2">
                        <span v-for="(tag, i) in form.tags" :key="tag" class="inline-flex items-center gap-1 rounded-full bg-primary-light/50 px-3 py-1 text-sm font-semibold text-primary-dark">
                            {{ tag }}<button type="button" aria-label="Remove tag" @click="form.tags.splice(i, 1)">×</button>
                        </span>
                    </div>
                    <div class="mt-2 flex gap-2">
                        <input id="tag-input" v-model="tagInput" list="tag-suggestions" placeholder="Type tag and press Add"
                            class="min-h-[44px] flex-1 rounded-xl border border-line px-3.5" @keydown.enter.prevent="addTag" />
                        <datalist id="tag-suggestions"><option v-for="tag in lookups.tags" :key="tag" :value="tag" /></datalist>
                        <AppButton variant="outline" @click="addTag">Add</AppButton>
                    </div>
                </div>

                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <AppInput v-model="form.source_title" label="Source title" />
                    <AppInput v-model="form.source_url" label="Source URL" type="url" :error="form.errors.source_url" />
                    <AppInput v-model="form.source_year_bs" label="Source year (BS)" />
                    <AppInput v-model="form.source_year_ad" label="Source year (AD)" type="number" />
                    <AppSelect v-model="form.examination_reference_id" label="Examination reference"
                        :options="[{ value: '', label: 'None' }, ...lookups.references.map((r) => ({ value: r.id, label: r.title_en }))]" />
                    <AppInput v-model="form.change_note" label="Change note (version history)" />
                </div>
            </AppCard>

            <div class="flex flex-wrap gap-3">
                <AppButton type="submit" :loading="form.processing">{{ isEdit ? 'Save new version' : 'Create draft' }}</AppButton>
                <AppButton variant="outline" :href="route(`${portal}.questions.index`)">Cancel</AppButton>
            </div>
        </form>

        <AppModal v-model="showPassageModal" title="New passage">
            <div class="grid gap-4">
                <AppInput v-model="passageForm.title_en" label="Title (English)" />
                <AppInput v-model="passageForm.title_ne" label="शीर्षक (नेपाली)" />
                <AppTextarea v-model="passageForm.body_en" label="Passage (English)" :rows="5" />
                <AppTextarea v-model="passageForm.body_ne" label="अनुच्छेद (नेपाली)" :rows="5" />
                <AppInput v-model="passageForm.source_title" label="Source title" />
                <AppInput v-model="passageForm.source_url" label="Source URL" type="url" />
            </div>
            <template #footer>
                <div class="flex justify-end gap-2">
                    <AppButton variant="outline" @click="showPassageModal = false">Cancel</AppButton>
                    <AppButton :loading="passageForm.processing" @click="createPassage">Create passage</AppButton>
                </div>
            </template>
        </AppModal>
    </component>
</template>
