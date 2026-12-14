<script setup>
import { computed, inject } from 'vue';
const props = defineProps({
    snapshot: { type: Object, required: true },
    answer: { type: Object, default: null },
    readonly: { type: Boolean, default: false },
    language: { type: String, default: 'bilingual' },
    answerKey: { type: Object, default: null },
    attemptId: { type: Number, default: null },
    attemptQuestionId: { type: Number, default: null },
});
const emit = defineEmits(['update:answer']);
const route = inject('route');
const locales = computed(() => props.language === 'bilingual' ? ['en', 'ne'] : [props.language]);
const selected = computed(() => props.answer?.selected ?? []);
function setSelected(keys) { emit('update:answer', { selected: keys }); }
function toggle(key) {
    if (props.readonly) return;
    if (props.snapshot.type === 'multiple_select') {
        setSelected(selected.value.includes(key) ? selected.value.filter(k => k !== key) : [...selected.value, key]);
    } else setSelected([key]);
}
function setMapping(left, right) {
    if (props.readonly) return;
    const mapping = { ...(props.answer?.mapping ?? {}) };
    if (right === '') delete mapping[left]; else mapping[left] = Number(right);
    emit('update:answer', { mapping });
}
const isCorrectKey = (key) => props.answerKey?.correct_keys?.includes(key);
</script>
<template>
    <div class="space-y-4">
        <div v-if="snapshot.passage" class="rounded-xl bg-[var(--surface)] p-4 text-sm">
            <p class="font-semibold">{{ snapshot.passage.title_en }} <span v-if="snapshot.passage.title_ne">/ {{ snapshot.passage.title_ne }}</span></p>
            <p v-if="locales.includes('en')" class="mt-2 whitespace-pre-wrap">{{ snapshot.passage.body_en }}</p>
            <p v-if="locales.includes('ne') && snapshot.passage.body_ne" class="mt-2 whitespace-pre-wrap">{{ snapshot.passage.body_ne }}</p>
        </div>
        <div v-for="loc in locales" :key="loc">
            <p v-if="snapshot.translations?.[loc]?.stem" class="whitespace-pre-wrap font-medium text-[var(--heading)]">{{ snapshot.translations[loc].stem }}</p>
        </div>
        <div v-if="attemptId && snapshot.images?.length" class="flex flex-wrap gap-3">
            <img v-for="(img, i) in snapshot.images" :key="i" :src="route('student.attempts.image', [attemptId, attemptQuestionId, i])"
                 :alt="img.alt_en || 'Question image'" class="max-h-72 rounded-xl border border-[var(--border)] object-contain" />
        </div>
        <div v-if="['single_choice','multiple_select','true_false'].includes(snapshot.type)" class="space-y-2">
            <label v-for="opt in snapshot.options" :key="opt.key"
                   class="flex min-h-[44px] cursor-pointer items-center gap-3 rounded-xl border p-3"
                   :class="[selected.includes(opt.key) ? 'border-[var(--primary)] bg-[var(--primary-light)]/30' : 'border-[var(--border)]',
                            answerKey && isCorrectKey(opt.key) ? 'ring-2 ring-green-500' : '']">
                <input :type="snapshot.type === 'multiple_select' ? 'checkbox' : 'radio'" :checked="selected.includes(opt.key)"
                       :disabled="readonly" class="h-5 w-5 accent-[var(--primary)]" @change="toggle(opt.key)" />
                <span>
                    <span v-for="loc in locales" :key="loc" class="block">{{ opt.translations?.[loc] }}</span>
                    <img v-if="attemptId && opt.image_path" :src="route('student.attempts.option-image', [attemptId, attemptQuestionId, opt.key])" alt="Option image" class="mt-2 max-h-40 rounded-lg object-contain" />
                </span>
                <span v-if="answerKey && isCorrectKey(opt.key)" class="ml-auto text-sm font-semibold text-green-600">Correct</span>
            </label>
        </div>
        <div v-else-if="snapshot.type === 'matching'" class="space-y-2">
            <div v-for="left in snapshot.match_lefts" :key="left.key" class="flex flex-wrap items-center gap-3 rounded-xl border border-[var(--border)] p-3">
                <span class="min-w-40 flex-1"><span v-for="loc in locales" :key="loc" class="block">{{ loc === 'en' ? left.en : left.ne }}</span></span>
                <select :disabled="readonly" :value="answer?.mapping?.[left.key] ?? ''" class="min-h-[44px] rounded-lg border border-[var(--border)] px-3"
                        @change="setMapping(left.key, $event.target.value)">
                    <option value="">Select match…</option>
                    <option v-for="right in snapshot.match_rights" :key="right.key" :value="right.key">{{ right.en }}<template v-if="right.ne"> / {{ right.ne }}</template></option>
                </select>
                <span v-if="answerKey" class="text-sm text-green-600">Answer: {{ snapshot.match_rights.find(r => r.key === answerKey.pairs?.[left.key])?.en }}</span>
            </div>
        </div>
        <div v-else-if="snapshot.type === 'numerical'">
            <input type="number" step="any" :disabled="readonly" :value="answer?.value ?? ''" placeholder="Your answer"
                   class="min-h-[44px] w-56 rounded-lg border border-[var(--border)] px-3"
                   @input="emit('update:answer', { value: $event.target.value })" />
            <span class="ml-2 text-sm text-[var(--text)]">{{ snapshot.numeric_unit_en }} {{ snapshot.numeric_unit_ne }}</span>
            <p v-if="answerKey" class="mt-2 text-sm font-semibold text-green-600">Correct answer: {{ answerKey.numeric_answer }}<span v-if="answerKey.numeric_tolerance"> ± {{ answerKey.numeric_tolerance }}</span></p>
        </div>
        <div v-if="answerKey?.explanations" class="rounded-xl bg-green-50 p-4 text-sm">
            <p class="font-semibold">Explanation</p>
            <p v-for="loc in locales" :key="loc" class="mt-1 whitespace-pre-wrap">{{ answerKey.explanations[loc] }}</p>
        </div>
    </div>
</template>
