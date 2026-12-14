<script setup>
import { inject } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
defineProps({ tests: Object });
const route = inject('route');
</script>
<template>
<Head title="Tests" /><StudentLayout>
<PageHeader title="Tests" subtitle="Published tests available to you." />
<AppEmptyState v-if="!tests.data.length" title="No tests available" description="Published tests will appear here." />
<div class="grid gap-4 md:grid-cols-2">
<AppCard v-for="t in tests.data" :key="t.id">
<div class="flex flex-wrap gap-2"><AppBadge>{{ t.access_type === 'paid' ? `Paid · ${t.currency} ${t.price}` : 'Free' }}</AppBadge>
<AppBadge v-if="t.in_progress_attempt_id" variant="accent">In progress</AppBadge>
<AppBadge v-if="!t.available" variant="neutral">Not available now</AppBadge></div>
<Link :href="route('student.tests.show', t.id)" class="mt-2 block text-lg font-semibold text-heading hover:text-primary">{{ t.title_en }}</Link>
<p class="text-sm">{{ t.title_ne }}</p>
<p class="mt-2 text-sm">{{ t.examination?.name_en || '' }} · {{ t.test_questions_count }} questions · {{ t.total_marks }} marks · {{ t.duration_minutes }} minutes</p>
<p class="text-sm">Attempts: {{ t.attempts_used }} used<span v-if="t.attempts_remaining !== null"> · {{ t.attempts_remaining }} remaining</span><span v-else> · unlimited</span></p>
<AppButton class="mt-3" :href="route('student.tests.show', t.id)">{{ t.in_progress_attempt_id ? 'Resume test' : 'View test' }}</AppButton>
</AppCard></div>
<AppPagination :links="tests.links" class="mt-4" />
</StudentLayout></template>
