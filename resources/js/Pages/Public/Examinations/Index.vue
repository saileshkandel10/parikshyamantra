<script setup>
import { inject, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';

const props = defineProps({
    categories: { type: Array, default: () => [] },
    examinations: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
});
const route = inject('route');
const search = ref(props.filters.search ?? '');
const category = ref(props.filters.category ?? '');

function applyFilters() {
    router.get(route('public.examinations.index'), {
        search: search.value || undefined,
        category: category.value || undefined,
    }, { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <Head title="Examinations">
        <meta name="description" content="Browse examinations in Nepal — Loksewa, banking, security, teaching, health, entrance, school and professional exams with published syllabi on ParikshyaMantra." />
    </Head>

    <PublicLayout>
        <section class="border-b border-line bg-surface">
            <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                <h1>Examinations · <span class="text-primary">परीक्षाहरू</span></h1>
                <p class="mt-3 max-w-2xl text-base">
                    Explore examination categories, conducting bodies, levels and positions, and published
                    syllabus versions — in English and Nepali.
                </p>
                <form class="mt-6 grid max-w-3xl gap-3 sm:grid-cols-[1fr_240px_auto]" @submit.prevent="applyFilters">
                    <AppInput v-model="search" label="Search examinations" placeholder="Name, Nepali name or code" />
                    <AppSelect
                        v-model="category" label="Category"
                        :options="categories.map((c) => ({ value: c.slug, label: c.name_en }))"
                    >
                        <option value="">All categories</option>
                    </AppSelect>
                    <div class="flex items-end">
                        <AppButton type="submit">Search</AppButton>
                    </div>
                </form>
            </div>
        </section>

        <section class="mx-auto w-full max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
            <h2 class="mb-5">Categories</h2>
            <AppEmptyState
                v-if="categories.length === 0"
                title="No categories published yet"
                description="Examination categories will appear here once administrators publish them."
            />
            <div v-else class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <AppCard v-for="cat in categories" :key="cat.slug">
                    <h3>
                        <Link :href="route('public.examinations.category', cat.slug)" class="hover:text-primary">
                            { cat.name_en }
                        </Link>
                    </h3>
                    <p class="mt-0.5 text-sm">{ cat.name_ne }</p>
                    <p v-if="cat.description_en" class="mt-2 line-clamp-3 text-sm">{ cat.description_en }</p>
                    <p class="mt-3 text-sm font-semibold text-primary-dark">
                        { cat.examinations_count } examination(s)
                    </p>
                    <div v-if="cat.children.length" class="mt-3 flex flex-wrap gap-1.5">
                        <Link
                            v-for="child in cat.children" :key="child.slug"
                            :href="route('public.examinations.category', child.slug)"
                            class="inline-flex min-h-[36px] items-center rounded-full bg-primary-light/50 px-3 text-[13px] font-semibold text-primary-dark hover:bg-primary-light"
                        >
                            { child.name_en }
                        </Link>
                    </div>
                </AppCard>
            </div>

            <h2 class="mb-5 mt-12">Examinations</h2>
            <AppEmptyState
                v-if="examinations.data.length === 0"
                title="No examinations found"
                description="No published examinations match your search yet. Please check back soon."
            />
            <div v-else class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">

                <AppCard v-for="exam in examinations.data" :key="exam.slug">
                    <p v-if="exam.category" class="text-[13px] font-semibold uppercase tracking-wide text-primary">
                        {{ exam.category.name_en }}
                    </p>
                    <h3 class="mt-1.5">
                        <Link :href="route('public.examinations.show', exam.slug)" class="hover:text-primary">
                            {{ exam.name_en }}
                        </Link>
                    </h3>
                    <p class="mt-0.5 text-sm">{{ exam.name_ne }}</p>
                    <p v-if="exam.organization" class="mt-2 text-sm">{{ exam.organization.name_en }}</p>
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        <AppBadge v-if="exam.code">{{ exam.code }}</AppBadge>
                        <AppBadge v-if="exam.mode" variant="secondary" class="capitalize">{{ exam.mode }}</AppBadge>
                    </div>
                    <AppButton variant="ghost" size="sm" :href="route('public.examinations.show', exam.slug)" class="mt-3 -ml-3">
                        View syllabus &amp; details →
                    </AppButton>
                </AppCard>

            </div>
            <div v-if="examinations.data.length" class="mt-8">
                <AppPagination :links="examinations.links" />
            </div>
        </section>
    </PublicLayout>
</template>
