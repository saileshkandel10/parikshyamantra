<script setup>
import { computed, inject } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';

const props = defineProps({ goals: Array, examinations: Array, categories: Array, levels: Array, recommended: Object });
const route = inject('route');
const form = useForm({ examination_id: '', examination_category_id: '', exam_level_id: '', target_date: '', is_primary: false });
const levelOptions = computed(() => [
    { value: '', label: 'No specific level' },
    ...props.levels.filter(l => !form.examination_id || l.examination_id == form.examination_id)
        .map(l => ({ value: l.id, label: l.name_en })),
]);
function submit() { form.post(route('student.goals.store'), { preserveScroll: true, onSuccess: () => form.reset() }); }
function makePrimary(goal) { router.patch(route('student.goals.update', goal.id), { is_primary: true }, { preserveScroll: true }); }
function remove(goal) { if (confirm(`Remove goal “${goal.label}”?`)) router.delete(route('student.goals.destroy', goal.id), { preserveScroll: true }); }
</script>
<template>
    <Head title="My examinations" />
    <StudentLayout>
        <PageHeader title="My examinations" subtitle="Select multiple examination goals. Recommendations, upcoming exams and materials follow these goals." />

        <div class="grid gap-5 lg:grid-cols-[1fr_380px]">
            <div>
                <AppEmptyState v-if="!goals.length" title="No examination goals yet"
                    description="Add your first goal — for example Loksewa, banking or an entrance examination." />
                <div v-else class="grid gap-4 sm:grid-cols-2">
                    <AppCard v-for="g in goals" :key="g.id">
                        <div class="flex flex-wrap gap-2">
                            <AppBadge v-if="g.is_primary" variant="accent">Primary goal</AppBadge>
                            <AppBadge v-if="g.level">{{ g.level.name_en }}</AppBadge>
                        </div>
                        <h3 class="mt-2 text-lg">{{ g.label }}</h3>
                        <p v-if="g.examination" class="text-sm">{{ g.examination.name_ne }}</p>
                        <p v-if="g.target_date" class="mt-1 text-sm">Target: {{ g.target_date }}</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <AppButton v-if="!g.is_primary" size="sm" variant="outline" @click="makePrimary(g)">Make primary</AppButton>
                            <AppButton size="sm" variant="ghost" @click="remove(g)">Remove</AppButton>
                        </div>
                    </AppCard>
                </div>

                <section v-if="recommended.tests.length || recommended.courses.length || recommended.materials.length" class="mt-8">
                    <h2 class="mb-3 text-xl">Recommended for your goals</h2>
                    <AppCard>
                        <ul class="space-y-3 text-sm">
                            <li v-for="t in recommended.tests" :key="`t${t.id}`">
                                <Link :href="route('student.tests.show', t.id)" class="font-semibold text-heading hover:text-primary">{{ t.title_en }}</Link>
                                <span class="block text-[13px] text-primary">{{ t.reason }} · test</span>
                            </li>
                            <li v-for="c in recommended.courses" :key="`c${c.id}`">
                                <Link :href="route('student.courses.show', c.id)" class="font-semibold text-heading hover:text-primary">{{ c.title_en }}</Link>
                                <span class="block text-[13px] text-primary">{{ c.reason }} · course</span>
                            </li>
                            <li v-for="m in recommended.materials" :key="`m${m.id}`">
                                <Link :href="route('student.materials.index')" class="font-semibold text-heading hover:text-primary">{{ m.title_en }}</Link>
                                <span class="block text-[13px] text-primary">{{ m.reason }} · material</span>
                            </li>
                        </ul>
                    </AppCard>
                </section>
            </div>

            <AppCard class="h-fit">
                <h2 class="mb-4 text-lg">Add examination goal</h2>
                <form class="space-y-4" @submit.prevent="submit">
                    <AppSelect v-model="form.examination_id" label="Examination"
                        :options="[{ value: '', label: 'Select examination…' }, ...examinations.map(e => ({ value: e.id, label: e.name_en }))]"
                        :error="form.errors.examination_id" />
                    <AppSelect v-model="form.examination_category_id" label="Or category"
                        :options="[{ value: '', label: 'Select category…' }, ...categories.map(c => ({ value: c.id, label: c.name_en }))]"
                        :error="form.errors.examination_category_id" />
                    <AppSelect v-model="form.exam_level_id" label="Level / position (optional)" :options="levelOptions" :error="form.errors.exam_level_id" />
                    <AppInput v-model="form.target_date" type="date" label="Target date (optional)" :error="form.errors.target_date" />
                    <label class="flex min-h-[44px] items-center gap-2 text-sm font-medium text-heading">
                        <input v-model="form.is_primary" type="checkbox" class="h-5 w-5 accent-[var(--primary)]" />
                        Make this my primary goal
                    </label>
                    <AppButton type="submit" :loading="form.processing" class="w-full">Add goal</AppButton>
                </form>
            </AppCard>
        </div>
    </StudentLayout>
</template>
