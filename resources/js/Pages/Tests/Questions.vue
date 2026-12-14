<script setup>
import { computed, inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppAlert from '@/Components/AppAlert.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppPagination from '@/Components/AppPagination.vue';
const props = defineProps({ portal: String, test: Object, rules: Array, pool: Object, filters: { type: Object, default: () => ({}) }, subjects: Array, topics: Array, readiness: Array });
const route = inject('route');
const Layout = computed(() => props.portal === 'teacher' ? TeacherLayout : AdminLayout);
const stem = (q) => q.translations?.find(t => t.locale === 'en')?.stem || q.translations?.[0]?.stem || '';
const qsearch = ref(props.filters.qsearch ?? ''); const subjectId = ref(props.filters.subject_id ?? '');
const difficulty = ref(props.filters.difficulty ?? ''); const type = ref(props.filters.type ?? '');
function filterPool() { router.get(route(`${props.portal}.tests.questions`, props.test.id), { qsearch: qsearch.value || undefined, subject_id: subjectId.value || undefined, difficulty: difficulty.value || undefined, type: type.value || undefined }, { preserveState: true, preserveScroll: true }); }
const addedIds = computed(() => props.test.test_questions.map(tq => tq.question_id));
function add(q) { router.post(route(`${props.portal}.tests.questions.add`, props.test.id), { question_id: q.id }, { preserveScroll: true }); }
function remove(tq) { router.delete(route(`${props.portal}.tests.questions.remove`, [props.test.id, tq.id]), { preserveScroll: true }); }
function move(index, dir) {
    const ids = props.test.test_questions.map(tq => tq.id);
    const j = index + dir; if (j < 0 || j >= ids.length) return;
    [ids[index], ids[j]] = [ids[j], ids[index]];
    router.post(route(`${props.portal}.tests.questions.reorder`, props.test.id), { ids }, { preserveScroll: true });
}
const sectionForm = useForm({ title_en: '', title_ne: '', subject_id: '' });
const ruleForm = useForm({ section_id: '', subject_id: '', topic_id: '', subtopic_id: '', difficulty: '', question_type: '', question_count: 5, marks_per_question: '', negative_marks: '' });
const topicOptions = computed(() => props.topics.filter(t => !ruleForm.subject_id || t.subject_id == ruleForm.subject_id));
</script>
<template>
<Head title="Test questions" /><Layout>
<PageHeader :title="`Questions — ${test.title_en}`" :subtitle="`${test.test_questions.length} questions · ${test.total_marks} total marks · status ${test.status.replaceAll('_',' ')}`">
<template #actions>
<AppButton variant="outline" :href="route(`${portal}.tests.preview`, test.id)">Preview</AppButton>
<AppButton variant="outline" :href="route(`${portal}.tests.show`, test.id)">Test detail</AppButton>
</template></PageHeader>
<AppAlert v-if="readiness.length" variant="warning" class="mb-4"><strong>Not ready to publish:</strong><ul class="list-disc pl-5"><li v-for="e in readiness" :key="e">{{ e }}</li></ul></AppAlert>
<AppAlert v-else variant="success" class="mb-4">Ready for submission / publication.</AppAlert>

<div class="grid gap-4 lg:grid-cols-2">
<AppCard><h2 class="mb-3 text-lg">Selected questions</h2>
<p v-if="!test.test_questions.length" class="text-sm">No questions yet. Add manually or generate from random rules.</p>
<div v-for="(tq, i) in test.test_questions" :key="tq.id" class="mb-2 flex items-start gap-2 rounded-xl border border-[var(--border)] p-3">
<span class="font-semibold">{{ i + 1 }}.</span>
<div class="min-w-0 flex-1"><p class="text-sm font-medium">{{ stem(tq.question) }}</p>
<p class="text-xs">{{ tq.question.type.replaceAll('_',' ') }} · {{ tq.question.subject?.name_en }} · {{ tq.marks_override ?? tq.question.marks }} marks <AppBadge v-if="tq.source==='random'">random</AppBadge></p></div>
<AppButton size="sm" variant="ghost" @click="move(i,-1)">↑</AppButton>
<AppButton size="sm" variant="ghost" @click="move(i,1)">↓</AppButton>
<AppButton size="sm" variant="ghost" @click="remove(tq)">Remove</AppButton>
</div></AppCard>

<div class="space-y-4">
<AppCard><h2 class="mb-3 text-lg">Add published questions</h2>
<div class="grid gap-3 md:grid-cols-2">
<AppInput v-model="qsearch" label="Search stem" />
<AppSelect v-model="subjectId" label="Subject" :options="[{value:'',label:'All subjects'},...subjects.map(s=>({value:s.id,label:s.name_en}))]" />
<AppSelect v-model="difficulty" label="Difficulty" :options="[{value:'',label:'Any'},...['easy','medium','hard','expert'].map(d=>({value:d,label:d}))]" />
<AppSelect v-model="type" label="Type" :options="[{value:'',label:'Any'},...['single_choice','multiple_select','true_false','matching','numerical'].map(d=>({value:d,label:d.replaceAll('_',' ')}))]" />
</div><AppButton class="mt-3" variant="outline" @click="filterPool">Filter pool</AppButton>
<div v-for="q in pool.data" :key="q.id" class="mt-3 flex items-start gap-2 rounded-xl border border-[var(--border)] p-3">
<div class="min-w-0 flex-1"><p class="text-sm font-medium">{{ stem(q) }}</p><p class="text-xs">{{ q.type.replaceAll('_',' ') }} · {{ q.difficulty }} · {{ q.subject?.name_en }} · {{ q.marks }} marks</p></div>
<AppButton size="sm" :disabled="addedIds.includes(q.id)" @click="add(q)">{{ addedIds.includes(q.id) ? 'Added' : 'Add' }}</AppButton>
</div><AppPagination :links="pool.links" class="mt-3" /></AppCard>

<AppCard><h2 class="mb-3 text-lg">Sections</h2>
<div v-for="s in test.sections" :key="s.id" class="mb-2 flex items-center gap-2 text-sm"><span class="flex-1">{{ s.title_en }} / {{ s.title_ne }}<span v-if="s.subject"> · {{ s.subject.name_en }}</span></span>
<AppButton size="sm" variant="ghost" @click="router.delete(route(`${portal}.tests.sections.destroy`,[test.id,s.id]),{preserveScroll:true})">Delete</AppButton></div>
<form class="grid gap-3 md:grid-cols-3" @submit.prevent="sectionForm.post(route(`${portal}.tests.sections.store`,test.id),{preserveScroll:true,onSuccess:()=>sectionForm.reset()})">
<AppInput v-model="sectionForm.title_en" label="Section (EN)" required /><AppInput v-model="sectionForm.title_ne" label="Section (NE)" required />
<AppSelect v-model="sectionForm.subject_id" label="Subject" :options="[{value:'',label:'None'},...subjects.map(s=>({value:s.id,label:s.name_en}))]" />
<AppButton type="submit" variant="outline">Add section</AppButton></form></AppCard>

<AppCard><h2 class="mb-3 text-lg">Random selection rules</h2>
<div v-for="rule in rules" :key="rule.id" class="mb-2 flex items-center gap-2 text-sm">
<span class="flex-1">{{ rule.question_count }} × {{ rule.subject_name || 'any subject' }}<span v-if="rule.topic_name"> / {{ rule.topic_name }}</span><span v-if="rule.difficulty"> · {{ rule.difficulty }}</span><span v-if="rule.question_type"> · {{ rule.question_type.replaceAll('_',' ') }}</span> — pool: <strong>{{ rule.pool_count }}</strong></span>
<AppButton size="sm" variant="ghost" @click="router.delete(route(`${portal}.tests.rules.destroy`,[test.id,rule.id]),{preserveScroll:true})">Delete</AppButton></div>
<form class="grid gap-3 md:grid-cols-3" @submit.prevent="ruleForm.post(route(`${portal}.tests.rules.store`,test.id),{preserveScroll:true})">
<AppSelect v-model="ruleForm.subject_id" label="Subject" :options="[{value:'',label:'Any'},...subjects.map(s=>({value:s.id,label:s.name_en}))]" />
<AppSelect v-model="ruleForm.topic_id" label="Topic" :options="[{value:'',label:'Any'},...topicOptions.map(t=>({value:t.id,label:t.name_en}))]" />
<AppSelect v-model="ruleForm.section_id" label="Section" :options="[{value:'',label:'None'},...test.sections.map(s=>({value:s.id,label:s.title_en}))]" />
<AppSelect v-model="ruleForm.difficulty" label="Difficulty" :options="[{value:'',label:'Any'},...['easy','medium','hard','expert'].map(d=>({value:d,label:d}))]" />
<AppSelect v-model="ruleForm.question_type" label="Type" :options="[{value:'',label:'Any'},...['single_choice','multiple_select','true_false','matching','numerical'].map(d=>({value:d,label:d.replaceAll('_',' ')}))]" />
<AppInput v-model="ruleForm.question_count" type="number" label="Count" required />
<AppInput v-model="ruleForm.marks_per_question" type="number" step="any" label="Marks each" />
<AppInput v-model="ruleForm.negative_marks" type="number" step="any" label="Negative each" />
<div class="flex items-end"><AppButton type="submit" variant="outline">Add rule</AppButton></div></form>
<AppButton class="mt-4" @click="router.post(route(`${portal}.tests.generate`,test.id),{},{preserveScroll:true})">Generate / regenerate random questions</AppButton>
<p class="mt-2 text-xs">Regenerating replaces only random picks; manual questions stay. Insufficient pool shows an error — never a silent partial fill.</p>
</AppCard></div></div>
</Layout></template>
