<script setup>
import { Head } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import TestCard from '@/Components/Student/TestCard.vue';
import MaterialCard from '@/Components/Student/MaterialCard.vue';
defineProps({ weakTopics: Array, recommendedTests: Array, recommendedMaterials: Array });
</script>
<template>
    <Head title="Weak-topic analysis" />
    <StudentLayout>
        <PageHeader title="Weak-topic analysis"
            subtitle="Topics with at least 3 attempted questions, weakest accuracy first — from your real attempts." />
        <AppEmptyState v-if="!weakTopics.length" title="Not enough data yet"
            description="Attempt more tests. Once you have answered at least 3 questions in a topic, weak topics appear here with practice recommendations." />
        <template v-else>
            <div class="grid gap-4 md:grid-cols-2">
                <AppCard v-for="w in weakTopics" :key="w.topic_id">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h3 class="text-lg">{{ w.label }}</h3>
                            <p class="text-sm">{{ w.subject }}</p>
                        </div>
                        <span class="text-2xl font-bold" :class="w.accuracy < 40 ? 'text-red-600' : w.accuracy < 70 ? 'text-accent' : 'text-primary'">
                            {{ w.accuracy }}%
                        </span>
                    </div>
                    <div class="mt-3 h-2.5 overflow-hidden rounded-full bg-primary-light/50">
                        <div class="h-full" :class="w.accuracy < 40 ? 'bg-red-500' : w.accuracy < 70 ? 'bg-accent' : 'bg-primary'"
                            :style="{ width: `${w.accuracy}%` }" />
                    </div>
                    <p class="mt-2 text-sm">{{ w.correct }} correct · {{ w.incorrect }} incorrect · {{ w.unattempted }} unattempted · {{ w.obtained }}/{{ w.marks }} marks</p>
                </AppCard>
            </div>
            <section v-if="recommendedTests.length" class="mt-8">
                <h2 class="mb-3 text-xl">Practice these topics</h2>
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <TestCard v-for="t in recommendedTests" :key="t.id" :test="t" />
                </div>
            </section>
            <section v-if="recommendedMaterials.length" class="mt-8">
                <h2 class="mb-3 text-xl">Study materials for weak topics</h2>
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <MaterialCard v-for="m in recommendedMaterials" :key="m.id" :material="m" />
                </div>
            </section>
        </template>
    </StudentLayout>
</template>
