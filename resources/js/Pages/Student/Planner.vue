<script setup>
import { computed, inject } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import StatCard from '@/Components/StatCard.vue';

const props = defineProps({
    plan: { type: Object, default: null }, progress: { type: Object, default: null },
    examinations: { type: Array, default: () => [] }, goal: { type: Object, default: null },
    revisionDue: { type: Array, default: () => [] },
    recommendations: { type: Object, default: () => ({}) },
});
const route = inject('route');
const form = useForm({
    examination_id: props.goal?.examination_id ?? '',
    target_date: props.goal?.target_date ?? '',
    daily_minutes: 90,
});
const today = new Date().toISOString().slice(0, 10);
const grouped = computed(() => {
    const groups = {};
    for (const t of props.plan?.tasks ?? []) {
        (groups[t.scheduled_on] ??= []).push(t);
    }
    return Object.entries(groups).sort().slice(0, 21);
});
function setStatus(task, status) {
    router.patch(route('student.planner.tasks.update', task.id), { status }, { preserveScroll: true });
}
</script>
<template>
    <Head title="Study planner" />
    <StudentLayout>
        <PageHeader title="Personalized study planner"
            subtitle="Generated from your goal, syllabus subjects and weak topics. Regenerate anytime." />
        <AppCard class="mb-6">
            <form class="grid gap-3 md:grid-cols-4" @submit.prevent="form.post(route('student.planner.generate'))">
                <label class="text-sm">Examination
                    <select v-model="form.examination_id" class="mt-1 w-full rounded-xl border border-line px-3 py-2.5">
                        <option value="">My goal / general</option>
                        <option v-for="e in examinations" :key="e.id" :value="e.id">{{ e.name_en }}</option>
                    </select></label>
                <label class="text-sm">Target date
                    <input v-model="form.target_date" type="date" required class="mt-1 w-full rounded-xl border border-line px-3 py-2.5" /></label>
                <label class="text-sm">Minutes per day
                    <input v-model.number="form.daily_minutes" type="number" min="15" max="720" step="15" required
                        class="mt-1 w-full rounded-xl border border-line px-3 py-2.5" /></label>
                <div class="flex items-end"><AppButton type="submit" :loading="form.processing" class="w-full">
                    {{ plan ? 'Regenerate plan' : 'Generate plan' }}</AppButton></div>
            </form>
            <p v-if="form.errors.target_date" class="mt-2 text-sm text-red-600">{{ form.errors.target_date }}</p>
        </AppCard>

        <template v-if="plan">
            <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
                <StatCard label="Plan" :value="plan.title" />
                <StatCard label="Target date" :value="String(plan.target_date).slice(0, 10)" />
                <StatCard label="Daily study" :value="`${plan.daily_minutes} min`" />
                <StatCard label="Progress" :value="`${progress?.percent ?? 0}%`" :note="`${progress?.done ?? 0}/${progress?.total ?? 0} tasks done`" />
            </div>
            <div class="mb-6 h-3 overflow-hidden rounded-full bg-primary-light/50">
                <div class="h-full bg-primary" :style="{ width: `${progress?.percent ?? 0}%` }" />
            </div>
            <div class="grid gap-5 lg:grid-cols-2">
                <AppCard v-for="[date, tasks] in grouped" :key="date">
                    <h3 class="mb-3 font-semibold text-heading">{{ date }}
                        <AppBadge v-if="date === today" variant="accent">Today</AppBadge></h3>
                    <ul class="space-y-3">
                        <li v-for="t in tasks" :key="t.id" class="rounded-xl bg-surface p-3 text-sm">
                            <div class="flex flex-wrap items-center gap-2">
                                <AppBadge>{{ t.task_type }}</AppBadge>
                                <span class="font-medium text-heading" :class="t.status === 'done' ? 'line-through opacity-60' : ''">{{ t.title }}</span>
                                <span class="text-body">{{ t.minutes }} min</span>
                            </div>
                            <p v-if="t.description" class="mt-1 text-body">{{ t.description }}</p>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <Link v-if="t.resource_url" :href="t.resource_url" class="font-semibold text-primary">Open resource</Link>
                                <button v-if="t.status !== 'done'" class="font-semibold text-green-700" @click="setStatus(t, 'done')">Mark done</button>
                                <button v-if="t.status === 'pending'" class="text-body" @click="setStatus(t, 'skipped')">Skip</button>
                                <button v-if="t.status !== 'pending'" class="text-body" @click="setStatus(t, 'pending')">Undo</button>
                            </div>
                        </li>
                    </ul>
                </AppCard>
            </div>
            <p v-if="(plan.tasks?.length ?? 0) > 84" class="mt-4 text-sm text-body">Showing the first 3 weeks of {{ plan.tasks.length }} tasks.</p>
        </template>
        <AppCard v-else>
            <p class="text-sm">No active plan yet. Choose your examination and target date above — weak topics get priority and weekly test days are built in.</p>
        </AppCard>

        <AppCard v-if="revisionDue.length" class="mt-6">
            <h2 class="mb-3 text-xl">Revision due now</h2>
            <ul class="space-y-1.5 text-sm">
                <li v-for="t in revisionDue" :key="t.topic_id">{{ t.topic }} <span class="text-body">({{ t.subject }}, {{ t.accuracy }}% accuracy, {{ t.days_overdue }} days overdue)</span></li>
            </ul>
        </AppCard>
    </StudentLayout>
</template>
