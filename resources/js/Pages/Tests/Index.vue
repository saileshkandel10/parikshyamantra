<script setup>
import { computed, inject, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
const props = defineProps({ portal: String, tests: Object, filters: { type: Object, default: () => ({}) }, examinations: { type: Array, default: () => [] } });
const route = inject('route');
const Layout = computed(() => props.portal === 'teacher' ? TeacherLayout : AdminLayout);
const search = ref(props.filters.search ?? ''); const status = ref(props.filters.status ?? '');
const access = ref(props.filters.access_type ?? ''); const examinationId = ref(props.filters.examination_id ?? '');
function apply() { router.get(route(`${props.portal}.tests.index`), { search: search.value || undefined, status: status.value || undefined, access_type: access.value || undefined, examination_id: examinationId.value || undefined }, { preserveState: true }); }
</script>
<template>
<Head title="Tests" /><Layout>
<PageHeader title="Tests" subtitle="Build, review and publish examination tests."><template #actions><AppButton :href="route(`${portal}.tests.create`)">New test</AppButton></template></PageHeader>
<AppCard class="mb-4"><div class="grid gap-3 md:grid-cols-5">
<AppInput v-model="search" label="Search" placeholder="Title or slug" />
<AppSelect v-model="status" label="Status" :options="[{value:'',label:'All statuses'},...['draft','submitted','under_review','approved','published','archived','rejected','correction_requested'].map(s=>({value:s,label:s.replaceAll('_',' ')}))]" />
<AppSelect v-model="access" label="Access" :options="[{value:'',label:'Free + paid'},{value:'free',label:'Free'},{value:'paid',label:'Paid'}]" />
<AppSelect v-model="examinationId" label="Examination" :options="[{value:'',label:'All examinations'},...examinations.map(e=>({value:e.id,label:e.name_en}))]" />
<div class="flex items-end"><AppButton variant="outline" @click="apply">Filter</AppButton></div>
</div></AppCard>
<AppEmptyState v-if="!tests.data.length" title="No tests yet" description="Create your first test and add published questions." />
<div v-else class="space-y-3">
<AppCard v-for="t in tests.data" :key="t.id"><div class="flex flex-wrap items-center gap-3">
<div class="min-w-0 flex-1"><Link :href="route(`${portal}.tests.show`, t.id)" class="font-semibold text-heading hover:text-primary">{{ t.title_en }}</Link>
<p class="text-sm">{{ t.title_ne }} · {{ t.examination?.name_en || 'No examination' }} · {{ t.test_questions_count }} questions · {{ t.total_marks }} marks · {{ t.duration_minutes }} min · {{ t.attempts_count }} attempts</p></div>
<AppBadge>{{ t.status.replaceAll('_',' ') }}</AppBadge><AppBadge variant="secondary">{{ t.access_type }}{{ t.access_type==='paid' ? ` ${t.currency} ${t.price}` : '' }}</AppBadge>
<AppButton size="sm" variant="outline" :href="route(`${portal}.tests.questions`, t.id)">Questions</AppButton>
<AppButton size="sm" variant="outline" :href="route(`${portal}.tests.preview`, t.id)">Preview</AppButton>
<AppButton size="sm" variant="ghost" :href="route(`${portal}.tests.edit`, t.id)">Edit</AppButton>
</div></AppCard></div>
<AppPagination :links="tests.links" class="mt-4" />
</Layout></template>
