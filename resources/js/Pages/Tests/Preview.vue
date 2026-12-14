<script setup>
import { computed, inject, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppAlert from '@/Components/AppAlert.vue';
import QuestionRenderer from '@/Components/QuestionRenderer.vue';
const props = defineProps({ portal: String, test: Object, items: Array, showKeys: Boolean, readiness: Array });
const route = inject('route');
const Layout = computed(() => props.portal === 'teacher' ? TeacherLayout : AdminLayout);
const language = ref(props.test.language_mode || 'bilingual');
const answers = ref({});
</script>
<template>
<Head title="Preview test" /><Layout>
<PageHeader :title="`Preview — ${test.title_en}`" :subtitle="`${items.length} questions · ${test.duration_minutes} minutes · student view${showKeys ? ' with answer keys' : ''}`">
<template #actions>
<AppButton variant="outline" :href="route(`${portal}.tests.preview`, { test: test.id, keys: showKeys ? undefined : 1 })">{{ showKeys ? 'Hide answer keys' : 'Show answer keys' }}</AppButton>
<AppButton variant="outline" :href="route(`${portal}.tests.show`, test.id)">Back to test</AppButton>
</template></PageHeader>
<AppAlert v-if="readiness.length" variant="warning" class="mb-4"><ul class="list-disc pl-5"><li v-for="e in readiness" :key="e">{{ e }}</li></ul></AppAlert>
<div class="mb-4 flex gap-2">
<AppButton v-for="l in ['en','ne','bilingual']" :key="l" size="sm" :variant="language===l?'primary':'outline'" @click="language=l">{{ l === 'bilingual' ? 'Bilingual' : l.toUpperCase() }}</AppButton>
</div>
<AppCard v-if="test.instructions_en || test.instructions_ne" class="mb-4">
<p v-if="language!=='ne'">{{ test.instructions_en }}</p><p v-if="language!=='en'">{{ test.instructions_ne }}</p></AppCard>
<AppCard v-for="(item, i) in items" :key="item.id" class="mb-4">
<p class="mb-3 text-sm font-semibold">Question {{ i + 1 }} · {{ item.marks }} marks<span v-if="item.negative_marks"> · −{{ item.negative_marks }} if wrong</span></p>
<QuestionRenderer :snapshot="item.question" :answer="answers[item.id] ?? null" :language="language" :answer-key="item.answer_key"
@update:answer="answers[item.id] = $event" />
</AppCard>
<p v-if="!items.length" class="text-sm">No questions added yet.</p>
</Layout></template>
