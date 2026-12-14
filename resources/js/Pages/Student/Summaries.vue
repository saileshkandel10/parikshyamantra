<script setup>
import { inject, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';

const props = defineProps({
    mode: String, modeLabel: String, disclaimer: String,
    summaries: { type: Array, default: () => [] },
    materials: { type: Array, default: () => [] },
    portal: { type: String, default: 'student' },
});
const route = inject('route');
const form = useForm({ title: '', text: '', study_material_id: '', file: null });
const openId = ref(props.summaries[0]?.id ?? null);
const answers = ref({});
function submit() {
    form.post(route(props.portal === 'teacher' ? 'teacher.summaries.store' : 'student.summaries.store'), {
        forceFormData: true, onSuccess: () => form.reset('text', 'title', 'file'),
    });
}
</script>
<template>
    <Head title="Notes summarizer" />
    <component :is="portal === 'teacher' ? TeacherLayout : StudentLayout">
        <PageHeader title="Notes summarizer" :subtitle="modeLabel" />
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">{{ disclaimer }}</div>
        <AppCard class="mb-6">
            <form class="space-y-3" @submit.prevent="submit">
                <input v-model="form.title" type="text" placeholder="Title (optional)" class="w-full rounded-xl border border-line px-4 py-2.5 text-sm" />
                <textarea v-model="form.text" rows="7" placeholder="Paste your notes here…"
                    class="w-full rounded-xl border border-line px-4 py-3 text-sm" />
                <div class="grid gap-3 md:grid-cols-2">
                    <label class="text-sm">Or pick a study material you can access
                        <select v-model="form.study_material_id" class="mt-1 w-full rounded-xl border border-line px-3 py-2.5">
                            <option value="">— none —</option>
                            <option v-for="m in materials" :key="m.id" :value="m.id">{{ m.title_en }}</option>
                        </select></label>
                    <label class="text-sm">Or upload .txt / .md / .pdf
                        <input type="file" accept=".txt,.md,.pdf" class="mt-1 w-full text-sm"
                            @change="form.file = $event.target.files[0]" /></label>
                </div>
                <AppButton type="submit" :loading="form.processing">Summarize</AppButton>
            </form>
        </AppCard>

        <div class="space-y-4">
            <AppCard v-for="s in summaries" :key="s.id">
                <button class="flex w-full items-center justify-between gap-2 text-left" @click="openId = openId === s.id ? null : s.id">
                    <span class="font-semibold text-heading">{{ s.title }}</span>
                    <AppBadge :variant="s.mode === 'ai' ? 'primary' : 'neutral'">{{ s.mode === 'ai' ? 'AI' : 'Basic mode' }}</AppBadge>
                </button>
                <div v-if="openId === s.id" class="mt-4 space-y-5 text-sm">
                    <div><h3 class="mb-1 font-semibold text-heading">Summary</h3><p class="whitespace-pre-wrap">{{ s.summary }}</p></div>
                    <div v-if="s.key_points?.length">
                        <h3 class="mb-1 font-semibold text-heading">Key points</h3>
                        <ul class="list-disc space-y-1 pl-5"><li v-for="(k, i) in s.key_points" :key="i">{{ k }}</li></ul>
                    </div>
                    <div v-if="s.flashcards?.length">
                        <h3 class="mb-2 font-semibold text-heading">Flashcards</h3>
                        <div class="grid gap-3 md:grid-cols-2">
                            <div v-for="(f, i) in s.flashcards" :key="i" class="rounded-xl bg-surface p-3">
                                <p>{{ f.question }}</p>
                                <details class="mt-2"><summary class="cursor-pointer font-semibold text-primary">Show answer</summary>
                                    <p class="mt-1">{{ f.answer }}</p></details>
                            </div>
                        </div>
                    </div>
                    <div v-if="s.self_check?.length">
                        <h3 class="mb-2 font-semibold text-heading">Self-check (personal practice)</h3>
                        <div v-for="(q, qi) in s.self_check" :key="qi" class="mb-4 rounded-xl bg-surface p-3">
                            <p class="mb-2">{{ q.question }}</p>
                            <div class="space-y-1.5">
                                <button v-for="(opt, oi) in q.options" :key="oi"
                                    class="block w-full rounded-lg px-3 py-2 text-left"
                                    :class="answers[`${s.id}-${qi}`] === undefined ? 'bg-white'
                                        : oi === q.answer_index ? 'bg-green-100 text-green-800'
                                        : answers[`${s.id}-${qi}`] === oi ? 'bg-red-100 text-red-700' : 'bg-white'"
                                    @click="answers[`${s.id}-${qi}`] = oi">{{ opt }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            </AppCard>
            <p v-if="!summaries.length" class="text-sm text-body">No summaries yet — paste notes above to create your first one.</p>
        </div>
    </component>
</template>
