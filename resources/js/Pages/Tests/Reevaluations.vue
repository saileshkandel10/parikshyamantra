<script setup>
import { inject, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
const props = defineProps({ requests: Object, filters: { type: Object, default: () => ({}) } });
const route = inject('route');
const status = ref(props.filters.status ?? '');
</script>
<template>
<Head title="Re-evaluations" /><AdminLayout>
<PageHeader title="Re-evaluation requests" subtitle="Review student re-evaluation requests and correct answer keys where needed." />
<div class="mb-4 flex items-end gap-3"><AppSelect v-model="status" label="Status" :options="[{value:'',label:'All'},...['requested','under_review','resolved','rejected'].map(s=>({value:s,label:s.replaceAll('_',' ')}))]" />
<AppButton variant="outline" @click="router.get(route('admin.reevaluations.index'),{status:status||undefined},{preserveState:true})">Filter</AppButton></div>
<AppEmptyState v-if="!requests.data.length" title="No requests" description="Student re-evaluation requests will appear here." />
<AppCard v-for="r in requests.data" :key="r.id" class="mb-3"><div class="flex flex-wrap items-center gap-3">
<div class="min-w-0 flex-1"><Link :href="route('admin.reevaluations.show', r.id)" class="font-semibold text-heading hover:text-primary">{{ r.attempt?.test?.title_en }}</Link>
<p class="text-sm">{{ r.user?.name }} ({{ r.user?.email }}) · {{ r.reason }}</p></div>
<AppBadge>{{ r.status.replaceAll('_',' ') }}</AppBadge><span class="text-sm">Score {{ r.old_score }}<span v-if="r.new_score!==null"> → {{ r.new_score }}</span></span>
</div></AppCard>
<AppPagination :links="requests.links" />
</AdminLayout></template>
