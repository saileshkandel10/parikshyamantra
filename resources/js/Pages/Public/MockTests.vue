<script setup>
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import Seo from '@/Components/Seo.vue';
import TestCard from '@/Components/Home/TestCard.vue';
import CategoryIcon from '@/Components/Home/CategoryIcon.vue';

const props = defineProps({
    tests: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    categories: { type: Array, default: () => [] },
    seo: { type: Object, default: () => ({}) },
});
const form = reactive({
    search: props.filters.search || '', category: props.filters.category || '',
    access: props.filters.access || (props.filters.free ? 'free' : ''), type: props.filters.type || '',
});
function apply() {
    const params = Object.fromEntries(Object.entries(form).filter(([, v]) => v));
    router.get('/mock-tests', params, { preserveState: true, preserveScroll: true });
}
function clear() { Object.keys(form).forEach(k => form[k] = ''); apply(); }
const quick = [
    { label: 'Daily Free Quiz', href: '/mock-tests?type=daily&free=1', icon: 'spark' },
    { label: 'Loksewa Mocks', href: '/mock-tests?category=government-loksewa', icon: 'landmark' },
    { label: 'Subject-Wise', href: '/mock-tests?type=subject', icon: 'book' },
    { label: 'Previous-Year', href: '/mock-tests?type=previous_year', icon: 'file' },
    { label: 'Full-Length', href: '/mock-tests?type=full_length', icon: 'target' },
    { label: 'Free Tests', href: '/mock-tests?free=1', icon: 'award' },
];
const inputCls = 'min-h-[48px] w-full rounded-xl border border-line bg-white px-3.5 text-[15px] text-heading outline-none focus:border-primary';
</script>
<template>
    <Seo :seo="seo" />
    <PublicLayout>
        <section class="bg-navy">
            <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                <p class="text-[13px] font-bold uppercase tracking-[0.14em] text-accent">Mock Tests</p>
                <h1 class="mt-2 text-white">Practice Like the Real Exam</h1>
                <p class="mt-2.5 max-w-2xl text-[15.5px] text-primary-light">
                    Timed mock tests with instant results, rank, subject analysis and weak-topic detection.
                </p>
                <div class="scrollbar-hide -mx-4 mt-7 flex gap-3 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0">
                    <Link v-for="q in quick" :key="q.label" :href="q.href"
                        class="inline-flex min-h-[48px] shrink-0 items-center gap-2 rounded-xl bg-white/10 px-4 text-sm font-bold text-white transition hover:bg-accent hover:text-navy">
                        <CategoryIcon :name="q.icon" class="h-5 w-5" />{{ q.label }}
                    </Link>
                </div>
            </div>
        </section>
        <section class="bg-surface">
            <div class="mx-auto w-full max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
                <form class="mb-8 grid gap-3 rounded-2xl border border-line bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr_auto]" @submit.prevent="apply">
                    <div>
                        <label class="sr-only" for="test-search">Search mock tests</label>
                        <input id="test-search" v-model="form.search" type="search" placeholder="Search mock tests…" :class="inputCls" />
                    </div>
                    <div>
                        <label class="sr-only" for="test-category">Category</label>
                        <select id="test-category" v-model="form.category" :class="inputCls" @change="apply">
                            <option value="">All categories</option>
                            <option v-for="c in categories" :key="c.slug" :value="c.slug">{{ c.name_en }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="sr-only" for="test-type">Test type</label>
                        <select id="test-type" v-model="form.type" :class="inputCls" @change="apply">
                            <option value="">All types</option>
                            <option value="practice">Practice</option>
                            <option value="mock">Mock</option>
                            <option value="examination">Examination</option>
                            <option value="daily">Daily quiz</option>
                            <option value="subject">Subject-wise</option>
                            <option value="previous_year">Previous-year</option>
                            <option value="full_length">Full-length</option>
                        </select>
                    </div>
                    <div>
                        <label class="sr-only" for="test-access">Price</label>
                        <select id="test-access" v-model="form.access" :class="inputCls" @change="apply">
                            <option value="">Free & paid</option>
                            <option value="free">Free only</option>
                            <option value="paid">Paid only</option>
                        </select>
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" class="min-h-[48px] flex-1 rounded-xl bg-primary px-5 text-sm font-bold text-white hover:bg-primary-dark">Filter</button>
                        <button type="button" class="min-h-[48px] rounded-xl border border-line px-4 text-sm font-semibold text-heading hover:border-primary" @click="clear">Clear</button>
                    </div>
                </form>

                <div v-if="tests.data.length" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    <TestCard v-for="test in tests.data" :key="test.id" :test="test" />
                </div>
                <div v-else class="rounded-3xl border border-dashed border-line bg-white px-6 py-14 text-center">
                    <h2>No mock tests found</h2>
                    <p class="mx-auto mt-2 max-w-md text-sm">Try a different category or type — new tests are published regularly.</p>
                    <button type="button" class="mt-5 min-h-[48px] rounded-xl bg-primary px-5 text-sm font-bold text-white hover:bg-primary-dark" @click="clear">Clear filters</button>
                </div>

                <nav v-if="tests.links && tests.last_page > 1" class="mt-10 flex flex-wrap justify-center gap-2" aria-label="Mock test pages">
                    <template v-for="(link, i) in tests.links" :key="i">
                        <Link v-if="link.url" :href="link.url" preserve-scroll
                            class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border px-3 text-sm font-semibold"
                            :class="link.active ? 'border-primary bg-primary text-white' : 'border-line bg-white text-heading hover:border-primary'"
                            v-html="link.label" />
                        <span v-else class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-line bg-white px-3 text-sm text-body" v-html="link.label" />
                    </template>
                </nav>
            </div>
        </section>
    </PublicLayout>
</template>
