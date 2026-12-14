<script setup>
import { inject, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
import QuestionRenderer from '@/Components/QuestionRenderer.vue';
const props = defineProps({ request: Object, questions: Array });
const route = inject('route');
const note = ref(props.request.resolution_note ?? '');
const overrides = ref({});
function act(action) {
    const ov = Object.entries(overrides.value).filter(([, v]) => v !== '').map(([id, v]) => {
        const q = props.questions.find(x => x.id == id);
        return q.snapshot.type === 'numerical'
            ? { attempt_question_id: Number(id), numeric_answer: Number(v), reason: note.value }
            : { attempt_question_id: Number(id), correct_keys: v.split(',').map(x => Number(x.trim())), reason: note.value };
    });
    router.post(route('admin.reevaluations.action', props.request.id),
        { action, resolution_note: note.value || undefined, overrides: ov }, { preserveScroll: true });
}
</script>
<template>
<Head title="Re-evaluation" /><AdminLayout>
<PageHeader :title="`Re-evaluation — ${request.attempt.test.title_en}`" :subtitle="`${request.user.name} · score ${request.old_score}`" />
<AppCard class="mb-4"><AppBadge>{{ request.status.replaceAll('_',' ') }}</AppBadge>
<p class="mt-2 text-sm"><strong>Student reason:</strong> {{ request.reason }}</p>
<AppTextarea v-model="note" label="Resolution note" :rows="2" class="mt-3" />
<div class="mt-3 flex flex-wrap gap-2">
<AppButton v-if="request.status==='requested'" variant="outline" @click="act('start_review')">Start review</AppButton>
<AppButton v-if="['requested','under_review'].includes(request.status)" @click="act('resolve')">Resolve & recompute</AppButton>
<AppButton v-if="['requested','under_review'].includes(request.status)" variant="accent" @click="act('reject')">Reject</AppButton>
</div>
<p class="mt-2 text-xs">To correct a key, enter new correct option keys (comma-separated, 0-based as shown in snapshot order) or a new numerical answer, then Resolve. Original snapshots stay preserved; overrides are audited.</p>
</AppCard>
<AppCard v-for="(q, i) in questions" :key="q.id" class="mb-4">
<p class="mb-3 text-sm font-semibold">Question {{ i + 1 }} · {{ q.marks }} marks · awarded {{ q.marks_awarded }}</p>
<QuestionRenderer :snapshot="q.snapshot" :answer="q.answer" readonly language="bilingual" :answer-key="q.answer_key" />
<label class="mt-3 block text-sm font-semibold">Key override
<input v-model="overrides[q.id]" class="mt-1 min-h-[44px] w-72 rounded-lg border border-[var(--border)] px-3"
:placeholder="q.snapshot.type==='numerical' ? 'New numerical answer' : 'e.g. 0 or 0,2'" /></label>
</AppCard>
</AdminLayout></template>
