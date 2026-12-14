<script setup>
import { computed, inject, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppIcon from '@/Components/AppIcon.vue';
import AppModal from '@/Components/AppModal.vue';
import QuestionRenderer from '@/Components/QuestionRenderer.vue';

const props = defineProps({ attempt: Object, test: Object, questions: Array });
const route = inject('route');
const current = ref(0);
const language = ref(props.test.language_mode || 'bilingual');
const saveState = ref('Saved');
const showSubmit = ref(false);
const sessionExpired = ref(false);
const submitting = ref(false);
// Server-authoritative timer: offset between server clock and client clock.
let serverOffset = new Date(props.attempt.server_now).getTime() - Date.now();
const remaining = ref(0);
const localKey = `pm-attempt-${props.attempt.id}-queue`;

const state = ref(props.questions.map(q => ({
    ...q, answer: q.answer ?? null, marked: !!q.is_marked_for_review, revision: q.client_revision ?? 0, dirty: false, timeSpent: q.time_spent_seconds ?? 0,
})));
// Restore offline-queued answers (newer local edits) after refresh/reconnect.
try {
    const queued = JSON.parse(localStorage.getItem(localKey) || '[]');
    for (const item of queued) {
        const row = state.value.find(q => q.id === item.id);
        if (row && item.revision >= row.revision) { row.answer = item.answer; row.marked = item.marked; row.dirty = true; }
    }
} catch { /* ignore */ }

const answeredCount = computed(() => state.value.filter(q => q.answer && (q.answer.selected?.length || q.answer.value || Object.keys(q.answer.mapping ?? {}).length)).length);
const markedCount = computed(() => state.value.filter(q => q.marked).length);
const timerText = computed(() => {
    const s = Math.max(0, remaining.value);
    const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60;
    return `${h ? h + ':' : ''}${String(m).padStart(2, '0')}:${String(sec).padStart(2, '0')}`;
});
function tick() {
    const row = state.value[current.value];
    if (row && document.visibilityState === 'visible') row.timeSpent = (row.timeSpent || 0) + 1;
    remaining.value = Math.floor((new Date(props.attempt.expires_at).getTime() - (Date.now() + serverOffset)) / 1000);
    if (remaining.value <= 0) submit(true);
}
function xsrf() {
    const m = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}
function persistQueue() {
    const dirty = state.value.filter(q => q.dirty).map(q => ({ id: q.id, answer: q.answer, marked: q.marked, revision: q.revision }));
    if (dirty.length) localStorage.setItem(localKey, JSON.stringify(dirty));
    else localStorage.removeItem(localKey);
}
const timers = {};
function queueSave(row) {
    row.dirty = true; persistQueue(); saveState.value = navigator.onLine ? 'Saving…' : 'Offline — queued';
    clearTimeout(timers[row.id]);
    timers[row.id] = setTimeout(() => save(row), 600);
}
async function save(row) {
    if (!navigator.onLine) { saveState.value = 'Offline — queued'; return; }
    try {
        const res = await fetch(route('student.attempts.save', [props.attempt.id, row.id]), {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-XSRF-TOKEN': xsrf() },
            body: JSON.stringify({ answer: row.answer, is_marked_for_review: row.marked, revision: row.revision, time_spent_seconds: Math.round(row.timeSpent || 0) }),
        });
        if (res.status === 401 || res.status === 419) { sessionExpired.value = true; saveState.value = 'Session expired — queued'; persistQueue(); return; }
        if (res.status === 409) {
            const data = await res.json();
            row.revision = data.server_revision; row.answer = data.server_answer; row.marked = data.is_marked_for_review;
            row.dirty = false; persistQueue(); saveState.value = 'Saved (synced)'; return;
        }
        if (res.status === 410) { submit(true); return; }
        if (!res.ok) throw new Error('save failed');
        const data = await res.json();
        row.revision = data.revision; row.dirty = false; persistQueue();
        saveState.value = state.value.some(q => q.dirty) ? 'Saving…' : 'Saved';
    } catch { saveState.value = 'Connection lost — queued'; persistQueue(); }
}
async function flushQueue() { const cur = state.value[current.value]; if (cur) cur.dirty = true; for (const row of state.value.filter(q => q.dirty)) await save(row); }
async function sync() {
    try {
        const res = await fetch(route('student.attempts.sync', props.attempt.id), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
        if (res.status === 401 || res.status === 419) { sessionExpired.value = true; return; }
        if (!res.ok) return;
        const data = await res.json();
        serverOffset = new Date(data.server_now).getTime() - Date.now();
        if (data.terminal) router.visit(route('student.attempts.result', props.attempt.id));
    } catch { /* offline: keep local queue */ }
}
async function submit(auto = false) {
    if (submitting.value) return;
    submitting.value = true; showSubmit.value = false;
    await flushQueue();
    const key = `pm-submit-${props.attempt.id}`;
    let idem = localStorage.getItem(key);
    if (!idem) { idem = `${props.attempt.uuid}-${Date.now()}`; localStorage.setItem(key, idem); }
    try {
        const res = await fetch(route('student.attempts.submit', props.attempt.id), {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-XSRF-TOKEN': xsrf(), 'Idempotency-Key': idem },
            body: JSON.stringify({ idempotency_key: idem }),
        });
        if (res.status === 401 || res.status === 419) { sessionExpired.value = true; submitting.value = false; return; }
        const data = await res.json();
        localStorage.removeItem(localKey);
        router.visit(data.result_url || route('student.attempts.result', props.attempt.id));
    } catch {
        submitting.value = false;
        if (!auto) saveState.value = 'Submit failed — check connection and retry';
        else setTimeout(() => submit(true), 5000);
    }
}
function onAnswer(row, answer) { row.answer = answer; queueSave(row); }
function toggleMark(row) { row.marked = !row.marked; queueSave(row); }
function clearAnswer(row) { row.answer = null; queueSave(row); }
function beforeUnload(e) { if (state.value.some(q => q.dirty)) { e.preventDefault(); e.returnValue = ''; } }
let tickTimer, syncTimer;
onMounted(() => {
    tick(); tickTimer = setInterval(tick, 1000);
    syncTimer = setInterval(sync, 30000);
    window.addEventListener('online', () => { saveState.value = 'Reconnected — saving…'; flushQueue(); sync(); });
    window.addEventListener('offline', () => { saveState.value = 'Offline — queued'; });
    window.addEventListener('beforeunload', beforeUnload);
    flushQueue();
});
onBeforeUnmount(() => { clearInterval(tickTimer); clearInterval(syncTimer); window.removeEventListener('beforeunload', beforeUnload); });
const q = computed(() => state.value[current.value]);
</script>
<template>
<Head :title="test.title_en" />
<div class="min-h-screen bg-[var(--surface)]">
<header class="sticky top-0 z-20 border-b border-[var(--border)] bg-white px-4 py-3">
<div class="mx-auto flex max-w-6xl flex-wrap items-center gap-3">
<div class="min-w-0 flex-1"><p class="truncate font-semibold text-heading">{{ test.title_en }}</p>
<p class="text-xs">{{ answeredCount }}/{{ state.length }} answered · {{ markedCount }} marked · {{ saveState }}</p></div>
<div class="flex gap-1">
<AppButton v-for="l in ['en','ne','bilingual']" :key="l" size="sm" :variant="language===l?'primary':'outline'" @click="language=l">{{ l==='bilingual'?'EN+ने':l.toUpperCase() }}</AppButton>
</div>
<div class="rounded-xl px-4 py-2 text-xl font-bold tabular-nums" :class="remaining < 300 ? 'bg-red-100 text-red-700' : 'bg-[var(--primary-light)]/40 text-[var(--primary-dark)]'">{{ timerText }}</div>
<AppButton variant="accent" :loading="submitting" @click="showSubmit=true">Submit</AppButton>
</div></header>

<div v-if="sessionExpired" class="mx-auto mt-4 max-w-6xl px-4">
<div class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm">
<strong>Session expired.</strong> Your answers are queued on this device. Log in again in a new tab, then return here — the same attempt resumes and queued answers are sent.
<a :href="route('login')" target="_blank" class="ml-2 font-semibold text-primary underline">Log in (new tab)</a>
<AppButton size="sm" variant="outline" class="ml-2" @click="sessionExpired=false; flushQueue(); sync()">Retry saving</AppButton>
</div></div>

<main class="mx-auto grid max-w-6xl gap-4 px-4 py-4 lg:grid-cols-[1fr_280px]">
<AppCard v-if="q">
<p class="mb-3 text-sm font-semibold">Question {{ current + 1 }} of {{ state.length }} · {{ q.marks }} marks<span v-if="q.negative_marks"> · −{{ q.negative_marks }} if wrong</span></p>
<QuestionRenderer :snapshot="q.snapshot" :answer="q.answer" :language="language"
:attempt-id="attempt.id" :attempt-question-id="q.id" @update:answer="onAnswer(q, $event)" />
<div class="mt-6 flex flex-wrap gap-2">
<AppButton variant="outline" :disabled="current===0" @click="current--">Previous</AppButton>
<AppButton variant="outline" @click="toggleMark(q)">{{ q.marked ? 'Unmark review' : 'Mark for review' }}</AppButton>
<AppButton variant="ghost" @click="clearAnswer(q)">Clear answer</AppButton>
<span class="flex-1"></span>
<AppButton v-if="current < state.length - 1" @click="current++">Next</AppButton>
<AppButton v-else variant="accent" @click="showSubmit=true">Review & submit</AppButton>
</div></AppCard>

<aside><AppCard><h2 class="mb-3 font-semibold">Question palette</h2>
<div class="grid grid-cols-5 gap-2">
<button v-for="(row, i) in state" :key="row.id" type="button" @click="current=i"
class="min-h-[44px] rounded-lg border text-sm font-semibold"
:class="[i===current ? 'ring-2 ring-[var(--primary)]' : '',
row.marked ? 'border-amber-400 bg-amber-100' : (row.answer && (row.answer.selected?.length || row.answer.value || Object.keys(row.answer.mapping ?? {}).length) ? 'border-green-400 bg-green-100' : 'border-[var(--border)] bg-white')]">
{{ i + 1 }}<AppIcon v-if="row.marked" name="flag" class="ml-0.5 inline h-3 w-3 align-[-1px]" /></button></div>
<div class="mt-3 space-y-1 text-xs"><p><span class="mr-1 inline-block h-3 w-3 rounded bg-green-200"></span>Answered</p>
<p><span class="mr-1 inline-block h-3 w-3 rounded bg-amber-200"></span>Marked for review</p>
<p><span class="mr-1 inline-block h-3 w-3 rounded border"></span>Unanswered</p></div>
<p class="mt-3 text-xs">Save status: <strong>{{ saveState }}</strong></p>
</AppCard></aside>
</main>

<AppModal v-model="showSubmit" title="Submit test?">
<p class="text-sm">Answered: <strong>{{ answeredCount }}</strong> · Unanswered: <strong>{{ state.length - answeredCount }}</strong> · Marked for review: <strong>{{ markedCount }}</strong></p>
<p class="mt-2 text-sm">After submission you cannot change answers. Scoring is done on the server.</p>
<template #footer><div class="flex justify-end gap-2">
<AppButton variant="outline" @click="showSubmit=false">Keep answering</AppButton>
<AppButton variant="accent" :loading="submitting" @click="submit(false)">Submit now</AppButton></div></template>
</AppModal>
</div></template>
