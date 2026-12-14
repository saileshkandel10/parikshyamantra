<script setup>
import { computed, inject, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppAlert from '@/Components/AppAlert.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
import BarBreakdown from '@/Components/BarBreakdown.vue';
import QuestionRenderer from '@/Components/QuestionRenderer.vue';
const props = defineProps({ attempt: Object, test: Object, released: Boolean, keysReleased: Boolean, rank: { type: Object, default: null }, subjectAnalysis: Array, questions: Array, reevaluations: Array });
const route = inject('route');
const language = ref(props.test.language_mode || 'bilingual');
const form = useForm({ reason: '' });
const explanations = ref({});
async function explain(q) {
    explanations.value[q.id] = 'Loading…';
    try {
        const m = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
        const res = await fetch(route('student.attempt-questions.explain', q.id), {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-XSRF-TOKEN': m ? decodeURIComponent(m[1]) : '' },
        });
        const data = await res.json();
        explanations.value[q.id] = data.explanation ? `${data.explanation}\n\n${data.disclaimer ?? ''}` : (data.error ?? 'Explanation unavailable.');
    } catch { explanations.value[q.id] = 'Explanation unavailable right now.'; }
}
const bars = computed(() => props.subjectAnalysis.map(s => ({ label: s.subject_en, value: Math.max(0, Number(s.obtained)), max: Number(s.total) })));
</script>
<template>
<Head title="Result" /><StudentLayout>
<PageHeader :title="`Result — ${test.title_en}`" :subtitle="`Attempt ${attempt.attempt_number} · ${attempt.status.replaceAll('_',' ')}`" />
<AppAlert v-if="!released" variant="info" class="mb-4">Your attempt has been submitted successfully. The result has not been released yet
({{ test.result_visibility.replaceAll('_',' ') }}). Check back later.</AppAlert>
<template v-else>
<div class="mb-4 grid gap-4 md:grid-cols-4">
<AppCard><p class="text-sm">Score</p><p class="text-3xl font-bold text-heading">{{ attempt.score }} / {{ attempt.total_marks }}</p><p>{{ attempt.percentage }}%</p>
<AppBadge v-if="attempt.passed !== null" :variant="attempt.passed ? 'success' : 'accent'">{{ attempt.passed ? 'Passed' : 'Not passed' }}</AppBadge></AppCard>
<AppCard><p class="text-sm">Correct</p><p class="text-3xl font-bold text-green-600">{{ attempt.correct_count }}</p></AppCard>
<AppCard><p class="text-sm">Incorrect</p><p class="text-3xl font-bold text-red-600">{{ attempt.incorrect_count }}</p></AppCard>
<AppCard><p class="text-sm">Unattempted</p><p class="text-3xl font-bold">{{ attempt.unattempted_count }}</p>
<p v-if="rank?.rank" class="mt-1 text-sm">Rank {{ rank.rank }} of {{ rank.total_students }} · Percentile {{ rank.percentile }}</p></AppCard>
</div>
<AppCard v-if="subjectAnalysis.length" class="mb-4"><h2 class="mb-3 text-lg">Subject-wise analysis</h2>
<BarBreakdown title="Obtained marks by subject" :items="bars" />
<div v-for="s in subjectAnalysis" :key="s.subject_id ?? s.subject_en" class="mt-2 text-sm">
<strong>{{ s.subject_en }}</strong>: {{ s.obtained }}/{{ s.total }} · correct {{ s.correct }} · incorrect {{ s.incorrect }} · unattempted {{ s.unattempted }}</div>
</AppCard>
<div class="mb-4 flex gap-2"><AppButton v-for="l in ['en','ne','bilingual']" :key="l" size="sm" :variant="language===l?'primary':'outline'" @click="language=l">{{ l==='bilingual'?'EN+ने':l.toUpperCase() }}</AppButton></div>
<AppAlert v-if="!keysReleased" variant="info" class="mb-4">Answer keys and explanations are not released yet ({{ test.answer_key_release.replaceAll('_',' ') }}).</AppAlert>
<AppCard v-for="(q, i) in questions" :key="q.id" class="mb-4">
<p class="mb-3 text-sm font-semibold">Question {{ i + 1 }} · {{ q.marks }} marks
<span v-if="q.marks_awarded !== null">· awarded {{ q.marks_awarded }}</span>
<AppBadge v-if="q.is_correct === true" variant="success">Correct</AppBadge>
<AppBadge v-else-if="q.is_correct === false" variant="accent">Incorrect</AppBadge>
<AppBadge v-else variant="neutral">Unattempted</AppBadge></p>
<QuestionRenderer :snapshot="q.snapshot" :answer="q.answer" readonly :language="language" :answer-key="q.answer_key"
:attempt-id="attempt.id" :attempt-question-id="q.id" />
<div v-if="keysReleased" class="mt-4">
<AppButton size="sm" variant="outline" @click="explain(q)">Explain this</AppButton>
<p v-if="explanations[q.id]" class="mt-3 whitespace-pre-wrap rounded-xl bg-surface p-3 text-sm">{{ explanations[q.id] }}</p>
</div>
</AppCard>
<AppCard><h2 class="mb-3 text-lg">Re-evaluation</h2>
<div v-for="r in reevaluations" :key="r.id" class="mb-3 rounded-xl bg-[var(--surface)] p-3 text-sm">
<AppBadge>{{ r.status.replaceAll('_',' ') }}</AppBadge><p class="mt-1">{{ r.reason }}</p>
<p v-if="r.resolution_note" class="mt-1"><strong>Resolution:</strong> {{ r.resolution_note }}</p>
<p v-if="r.new_score !== null">Score: {{ r.old_score }} → {{ r.new_score }}</p></div>
<form @submit.prevent="form.post(route('student.attempts.reevaluation', attempt.id), { preserveScroll: true, onSuccess: () => form.reset() })">
<AppTextarea v-model="form.reason" label="Reason for re-evaluation" required :error="form.errors.reason" />
<AppButton class="mt-3" type="submit" variant="outline" :loading="form.processing">Request re-evaluation</AppButton></form>
</AppCard>
</template>
</StudentLayout></template>
