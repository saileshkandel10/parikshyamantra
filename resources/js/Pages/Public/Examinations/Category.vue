<script setup>
import { inject, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppInput from '@/Components/AppInput.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';

const props = defineProps({
    category: { type: Object, required: true },
    examinations: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
});
const route = inject('route');
const search = ref(props.filters.search ?? '');

function applySearch() {
    router.get(route('public.examinations.category', props.category.slug), {
        search: search.value || undefined,
    }, { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <Head :title="category.name_en">
        <meta name="description" :content="category.description_en || `${category.name_en} examinations and published syllabi on ParikshyaMantra.`" />
    </Head>

    <PublicLayout>
        <section class="border-b border-line bg-surface">
            <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                <nav class="mb-3 text-sm font-medium" aria-label="Breadcrumb">
                    <Link :href="route('public.examinations.index')" class="text-primary hover:text-primary-dark">Examinations</Link>
                    <template v-if="category.parent">
                        <span class="mx-1.5">/</span>
                        <Link :href="route('public.examinations.category', category.parent.slug)" class="text-primary hover:text-primary-dark">
                            { category.parent.name_en }
                        </Link>
                    </template>
                    <span class="mx-1.5">/</span>
                    <span class="text-heading">{ category.name_en }</span>
                </nav>
                <h1>{ category.name_en }</h1>
                <p class="mt-1 text-lg">{ category.name_ne }</p>
                <p v-if="category.description_en" class="mt-3 max-w-3xl text-base">{ category.description_en }</p>
                <p v-if="category.description_ne" class="mt-2 max-w-3xl text-base">{ category.description_ne }</p>
                <div v-if="category.children.length" class="mt-5 flex flex-wrap gap-2">
                    <Link
                        v-for="child in category.children" :key="child.slug"
                        :href="route('public.examinations.category', child.slug)"
                        class="inline-flex min-h-[44px] items-center rounded-full bg-primary-light/50 px-4 text-sm font-semibold text-primary-dark hover:bg-primary-light"
                    >
                        { child.name_en } · { child.examinations_count }
                    </Link>
                </div>
                <form class="mt-6 grid max-w-xl gap-3 sm:grid-cols-[1fr_auto]" @submit.prevent="applySearch">
                    <AppInput v-model="search" label="Search in this category" placeholder="Name, Nepali name or code" />
                    <div class="flex items-end">
                        <AppButton type="submit">Search</AppButton>
                    </div>
                </form>
            </div>
        </section>

        <section class="mx-auto w-full max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
            <AppEmptyState
                v-if="examinations.data.length === 0"
                title="No examinations published yet"
                description="Examinations in this category will appear here once administrators publish them."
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
