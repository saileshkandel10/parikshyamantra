<script setup>
import { inject } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppAlert from '@/Components/AppAlert.vue';
const props = defineProps({ test: Object, questionCount: Number, attemptsUsed: Number, attemptsRemaining: { type: Number, default: null }, inProgressAttemptId: { type: Number, default: null }, available: Boolean, myAttempts: Array, hasAccess: { type: Boolean, default: true } });
const route = inject('route');
function start() { router.post(route('student.tests.start', props.test.id)); }
</script>
<template>
<Head :title="test.title_en" /><StudentLayout>
<PageHeader :title="test.title_en" :subtitle="test.title_ne" />
<AppAlert v-if="test.access_type==='paid' && !hasAccess" variant="warning" class="mb-4">This is a paid test ({{ test.currency }} {{ test.price }}). Add it to cart, pay manually and upload proof — access activates after verification.
<AppButton class="ml-3" size="sm" @click="router.post(route('student.cart.add'), { type: 'exam_test', id: test.id })">Add to cart</AppButton></AppAlert>
<AppAlert v-else-if="!available" variant="warning" class="mb-4">This test is not available right now.<span v-if="test.starts_at"> Starts {{ new Date(test.starts_at).toLocaleString() }}.</span><span v-if="test.ends_at"> Ends {{ new Date(test.ends_at).toLocaleString() }}.</span></AppAlert>
<AppCard class="mb-4">
<div class="grid gap-3 text-sm md:grid-cols-3">
<p><strong>Questions:</strong> {{ questionCount }}</p><p><strong>Total marks:</strong> {{ test.total_marks }}</p>
<p><strong>Duration:</strong> {{ test.duration_minutes }} minutes</p>
<p><strong>Passing:</strong> {{ test.passing_marks ?? (test.passing_percentage + '%') }}</p>
<p><strong>Negative marking:</strong> {{ test.negative_marking_mode.replaceAll('_',' ') }}</p>
<p><strong>Attempts:</strong> {{ attemptsUsed }} used<span v-if="attemptsRemaining!==null"> · {{ attemptsRemaining }} remaining</span><span v-else> · unlimited</span></p>
</div>
<div v-if="test.description_en || test.description_ne" class="mt-4"><p>{{ test.description_en }}</p><p>{{ test.description_ne }}</p></div>
<div v-if="test.instructions_en || test.instructions_ne" class="mt-4 rounded-xl bg-[var(--surface)] p-4">
<p class="font-semibold">Instructions</p><p class="whitespace-pre-wrap">{{ test.instructions_en }}</p><p class="whitespace-pre-wrap">{{ test.instructions_ne }}</p></div>
<p class="mt-4 text-sm">The timer is controlled by the server. Answers auto-save; you can refresh or reconnect and resume the same attempt. The attempt auto-submits when time expires.</p>
<AppButton class="mt-4" size="lg" :disabled="(test.access_type==='paid' && !hasAccess) || (!available && !inProgressAttemptId) || (attemptsRemaining===0 && !inProgressAttemptId)" @click="start">
{{ inProgressAttemptId ? 'Resume attempt' : 'Start test' }}</AppButton>
</AppCard>
<AppCard v-if="myAttempts.length"><h2 class="mb-3 text-lg">My attempts</h2>
<div v-for="a in myAttempts" :key="a.id" class="mb-2 flex flex-wrap items-center gap-2 text-sm">
<span class="flex-1">Attempt {{ a.attempt_number }} · {{ new Date(a.started_at).toLocaleString() }}</span>
<AppBadge>{{ a.status.replaceAll('_',' ') }}</AppBadge>
<span v-if="a.result_released_at && a.score!==null">{{ a.score }}/{{ a.total_marks }}</span>
<Link v-if="a.status!=='in_progress'" :href="route('student.attempts.result', a.id)" class="font-semibold text-primary">Result</Link>
<Link v-else :href="route('student.attempts.show', a.id)" class="font-semibold text-primary">Resume</Link>
</div></AppCard>
</StudentLayout></template>
