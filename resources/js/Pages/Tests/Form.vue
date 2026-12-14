<script setup>
import { computed, inject } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
const props = defineProps({ portal: String, test: { type: Object, default: null }, examinations: Array, categories: Array, syllabusVersions: Array, organizations: Array });
const route = inject('route');
const Layout = computed(() => props.portal === 'teacher' ? TeacherLayout : AdminLayout);
const t = props.test ?? {};
const dt = (v) => v ? v.slice(0, 16) : '';
const form = useForm({
    title_en: t.title_en ?? '', title_ne: t.title_ne ?? '', slug: t.slug ?? '',
    description_en: t.description_en ?? '', description_ne: t.description_ne ?? '',
    instructions_en: t.instructions_en ?? '', instructions_ne: t.instructions_ne ?? '',
    examination_id: t.examination_id ?? '', examination_category_id: t.examination_category_id ?? '',
    syllabus_version_id: t.syllabus_version_id ?? '', organization_id: t.organization_id ?? '',
    visibility: t.visibility ?? 'platform', duration_minutes: t.duration_minutes ?? 60,
    passing_marks: t.passing_marks ?? '', passing_percentage: t.passing_percentage ?? '',
    negative_marking_mode: t.negative_marking_mode ?? 'per_question', negative_marks_global: t.negative_marks_global ?? '',
    question_count_target: t.question_count_target ?? '', max_attempts: t.max_attempts ?? '',
    test_type: t.test_type ?? 'mock', access_type: t.access_type ?? 'free', price: t.price ?? '',
    starts_at: dt(t.starts_at), ends_at: dt(t.ends_at),
    result_visibility: t.result_visibility ?? 'immediate', answer_key_release: t.answer_key_release ?? 'after_result',
    answer_key_release_at: dt(t.answer_key_release_at),
    shuffle_questions: !!t.shuffle_questions, shuffle_options: !!t.shuffle_options,
    multiple_select_scoring: t.multiple_select_scoring ?? 'all_or_nothing', language_mode: t.language_mode ?? 'bilingual',
});
function submit() {
    if (props.test) form.put(route(`${props.portal}.tests.update`, props.test.id));
    else form.post(route(`${props.portal}.tests.store`));
}
const opt = (arr) => arr.map(v => ({ value: v, label: v.replaceAll('_', ' ') }));
</script>
<template>
<Head :title="test ? 'Edit test' : 'New test'" /><Layout>
<PageHeader :title="test ? 'Edit test' : 'New test'" subtitle="Configure the test. Questions are added in the next step." />
<form @submit.prevent="submit" class="space-y-4">
<AppCard><h2 class="mb-4 text-lg">Basic information</h2><div class="grid gap-4 md:grid-cols-2">
<AppInput v-model="form.title_en" label="Title (English)" required :error="form.errors.title_en" />
<AppInput v-model="form.title_ne" label="Title (Nepali)" required :error="form.errors.title_ne" />
<AppInput v-model="form.slug" label="Slug (optional)" :error="form.errors.slug" />
<AppSelect v-model="form.language_mode" label="Language" :options="opt(['en','ne','bilingual'])" />
<AppTextarea v-model="form.description_en" label="Description (English)" />
<AppTextarea v-model="form.description_ne" label="Description (Nepali)" />
<AppTextarea v-model="form.instructions_en" label="Instructions (English)" />
<AppTextarea v-model="form.instructions_ne" label="Instructions (Nepali)" />
</div></AppCard>
<AppCard><h2 class="mb-4 text-lg">Examination mapping & visibility</h2><div class="grid gap-4 md:grid-cols-2">
<AppSelect v-model="form.examination_id" label="Examination" :options="[{value:'',label:'None'},...examinations.map(e=>({value:e.id,label:e.name_en}))]" />
<AppSelect v-model="form.examination_category_id" label="Category" :options="[{value:'',label:'None'},...categories.map(c=>({value:c.id,label:c.name_en}))]" />
<AppSelect v-model="form.syllabus_version_id" label="Syllabus version" :options="[{value:'',label:'None'},...syllabusVersions.map(s=>({value:s.id,label:`${s.title_en} (${s.version_label})`}))]" />
<AppSelect v-model="form.visibility" label="Visibility" :options="opt(['platform','organization','private'])" />
<AppSelect v-if="form.visibility==='organization'" v-model="form.organization_id" label="Organization" :options="[{value:'',label:'Select…'},...organizations.map(o=>({value:o.id,label:o.name}))]" :error="form.errors.organization_id" />
</div></AppCard>
<AppCard><h2 class="mb-4 text-lg">Exam rules</h2><div class="grid gap-4 md:grid-cols-3">
<AppInput v-model="form.duration_minutes" type="number" label="Duration (minutes)" required />
<AppInput v-model="form.question_count_target" type="number" label="Question count target" />
<AppInput v-model="form.max_attempts" type="number" label="Max attempts (blank = unlimited)" />
<AppInput v-model="form.passing_marks" type="number" step="any" label="Passing marks" />
<AppInput v-model="form.passing_percentage" type="number" step="any" label="Or passing %" />
<AppSelect v-model="form.negative_marking_mode" label="Negative marking" :options="opt(['none','per_question','global'])" />
<AppInput v-if="form.negative_marking_mode==='global'" v-model="form.negative_marks_global" type="number" step="any" label="Global negative marks" />
<AppSelect v-model="form.multiple_select_scoring" label="Multiple-select scoring" :options="opt(['all_or_nothing','partial'])" />
<label class="flex items-center gap-2 pt-7"><input v-model="form.shuffle_questions" type="checkbox" class="h-5 w-5 accent-[var(--primary)]" /> Shuffle questions</label>
<label class="flex items-center gap-2 pt-7"><input v-model="form.shuffle_options" type="checkbox" class="h-5 w-5 accent-[var(--primary)]" /> Shuffle options</label>
</div></AppCard>
<AppCard><h2 class="mb-4 text-lg">Access, availability & results</h2><div class="grid gap-4 md:grid-cols-3">
<AppSelect v-model="form.test_type" label="Test type" :options="opt(['practice','mock','examination'])" />
<AppSelect v-model="form.access_type" label="Access" :options="opt(['free','paid'])" />
<AppInput v-if="form.access_type==='paid'" v-model="form.price" type="number" step="any" label="Price (NPR)" hint="Paid tests stay locked until the payments phase." />
<AppInput v-model="form.starts_at" type="datetime-local" label="Starts at" />
<AppInput v-model="form.ends_at" type="datetime-local" label="Ends at" />
<AppSelect v-model="form.result_visibility" label="Result visibility" :options="opt(['immediate','after_end','manual','hidden'])" />
<AppSelect v-model="form.answer_key_release" label="Answer-key release" :options="opt(['immediate','after_result','never','on_date'])" />
<AppInput v-if="form.answer_key_release==='on_date'" v-model="form.answer_key_release_at" type="datetime-local" label="Release answer key at" />
</div></AppCard>
<div class="flex gap-2"><AppButton type="submit" :loading="form.processing">{{ test ? 'Save test' : 'Create & add questions' }}</AppButton>
<AppButton variant="outline" :href="route(`${portal}.tests.index`)">Cancel</AppButton></div>
</form></Layout></template>
