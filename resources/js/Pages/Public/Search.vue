<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import Seo from '@/Components/Seo.vue';
import CourseCard from '@/Components/Home/CourseCard.vue';
import TestCard from '@/Components/Home/TestCard.vue';

const props = defineProps({
    q: { type: String, default: '' },
    results: { type: Object, default: () => ({}) },
    seo: { type: Object, default: () => ({}) },
});
const query = ref(props.q);
function submit() { router.get('/search', query.value.trim() ? { q: query.value.trim() } : {}); }
const total = computed(() => Object.values(props.results).reduce((n, g) => n + (g?.length || 0), 0));
const groups = [
    { key: 'examinations', label: 'Examinations' },
    { key: 'courses', label: 'Courses' },
    { key: 'tests', label: 'Mock Tests' },
    { key: 'materials', label: 'Study Materials' },
    { key: 'articles', label: 'Articles & Current Affairs' },
    { key: 'notices', label: 'Notices' },
];
</script>
<template>
    <Seo :seo="seo" />
    <PublicLayout>
        <section class="bg-navy">
            <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                <h1 class="text-white">Search ParikshyaMantra</h1>
                <form class="mt-6 flex max-w-2xl items-center gap-2 rounded-2xl bg-white p-1.5 shadow-xl" role="search" @submit.prevent="submit">
                    <label class="sr-only" for="search-page-input">Search examinations, courses, tests and materials</label>
                    <input id="search-page-input" v-model="query" type="search" placeholder="कुन परीक्षाको तयारी गर्दै हुनुहुन्छ?"
                        class="min-h-[48px] min-w-0 flex-1 bg-transparent px-3 text-[15.5px] text-heading outline-none" />
                    <button type="submit" class="min-h-[48px] shrink-0 rounded-xl bg-primary px-5 text-sm font-bold text-white hover:bg-primary-dark">Search</button>
                </form>
                <p v-if="q" class="mt-4 text-sm font-medium text-primary-light">
                    {{ total }} result{{ total === 1 ? '' : 's' }} for “{{ q }}”
                </p>
            </div>
        </section>
        <section class="bg-surface">
            <div class="mx-auto w-full max-w-7xl space-y-12 px-4 py-12 sm:px-6 lg:px-8">
                <template v-for="group in groups" :key="group.key">
                    <div v-if="results[group.key]?.length">
                        <h2 class="mb-5">{{ group.label }}</h2>
                        <div v-if="group.key === 'courses'" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                            <CourseCard v-for="c in results.courses" :key="c.id" :course="c" />
                        </div>
                        <div v-else-if="group.key === 'tests'" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                            <TestCard v-for="t in results.tests" :key="t.id" :test="t" />
                        </div>
                        <div v-else class="grid gap-4 md:grid-cols-2">
                            <Link v-for="(item, i) in results[group.key]" :key="i" :href="item.href"
                                class="rounded-2xl border border-line bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-md">
                                <span class="text-[12px] font-bold uppercase tracking-wide text-accent-dark">
                                    {{ item.subtitle || item.category?.name_en || item.type || group.label }}
                                </span>
                                <span class="mt-1 block text-[16px] font-bold text-heading">{{ item.title || item.title_en }}</span>
                                <span v-if="item.title_ne" class="mt-0.5 block text-sm">{{ item.title_ne }}</span>
                            </Link>
                        </div>
                    </div>
                </template>
                <div v-if="q && total === 0" class="rounded-3xl border border-dashed border-line bg-white px-6 py-14 text-center">
                    <h2>No results for “{{ q }}”</h2>
                    <p class="mx-auto mt-2 max-w-md text-sm">Check the spelling, or browse examinations, courses and free mock tests.</p>
                    <div class="mt-5 flex flex-wrap justify-center gap-3">
                        <Link href="/examinations" class="inline-flex min-h-[48px] items-center rounded-xl bg-primary px-5 text-sm font-bold text-white hover:bg-primary-dark">Examinations</Link>
                        <Link href="/courses" class="inline-flex min-h-[48px] items-center rounded-xl border border-line bg-white px-5 text-sm font-bold text-primary">All Courses</Link>
                        <Link href="/mock-tests?free=1" class="inline-flex min-h-[48px] items-center rounded-xl border border-line bg-white px-5 text-sm font-bold text-primary">Free Mock Tests</Link>
                    </div>
                </div>
                <div v-if="!q" class="rounded-3xl border border-dashed border-line bg-white px-6 py-14 text-center">
                    <h2>What are you preparing for?</h2>
                    <p class="mx-auto mt-2 max-w-md text-sm">Search Loksewa, banking, CEE, IOE, teaching and more — across examinations, courses, mock tests, materials and notices.</p>
                </div>
            </div>
        </section>
    </PublicLayout>
</template>
