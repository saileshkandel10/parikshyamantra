<script setup>
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import Seo from '@/Components/Seo.vue';
import CourseCard from '@/Components/Home/CourseCard.vue';
import SectionHeading from '@/Components/Home/SectionHeading.vue';

const props = defineProps({
    courses: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    categories: { type: Array, default: () => [] },
    seo: { type: Object, default: () => ({}) },
});
const form = reactive({
    search: props.filters.search || '', category: props.filters.category || '',
    access: props.filters.access || '', level: props.filters.level || '', sort: props.filters.sort || '',
});
function apply() {
    const params = Object.fromEntries(Object.entries(form).filter(([, v]) => v));
    router.get('/courses', params, { preserveState: true, preserveScroll: true });
}
function clear() { Object.keys(form).forEach(k => form[k] = ''); apply(); }
const inputCls = 'min-h-[48px] w-full rounded-xl border border-line bg-white px-3.5 text-[15px] text-heading outline-none focus:border-primary';
</script>
<template>
    <Seo :seo="seo" />
    <PublicLayout>
        <section class="bg-navy">
            <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                <p class="text-[13px] font-bold uppercase tracking-[0.14em] text-accent">All Courses</p>
                <h1 class="mt-2 text-white">Courses for Every Examination</h1>
                <p class="mt-2.5 max-w-2xl text-[15.5px] text-primary-light">
                    Loksewa, banking, teaching, security, health and entrance preparation — in Nepali and English.
                </p>
            </div>
        </section>
        <section class="bg-surface">
            <div class="mx-auto w-full max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
                <form class="mb-8 grid gap-3 rounded-2xl border border-line bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr_1fr_auto]" @submit.prevent="apply">
                    <div>
                        <label class="sr-only" for="course-search">Search courses</label>
                        <input id="course-search" v-model="form.search" type="search" placeholder="Search courses…" :class="inputCls" />
                    </div>
                    <div>
                        <label class="sr-only" for="course-category">Category</label>
                        <select id="course-category" v-model="form.category" :class="inputCls" @change="apply">
                            <option value="">All categories</option>
                            <option v-for="c in categories" :key="c.slug" :value="c.slug">{{ c.name_en }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="sr-only" for="course-access">Price</label>
                        <select id="course-access" v-model="form.access" :class="inputCls" @change="apply">
                            <option value="">Free & paid</option>
                            <option value="free">Free only</option>
                            <option value="paid">Paid only</option>
                        </select>
                    </div>
                    <div>
                        <label class="sr-only" for="course-level">Level</label>
                        <select id="course-level" v-model="form.level" :class="inputCls" @change="apply">
                            <option value="">All levels</option>
                            <option value="beginner">Beginner</option>
                            <option value="intermediate">Intermediate</option>
                            <option value="advanced">Advanced</option>
                            <option value="all">All levels course</option>
                        </select>
                    </div>
                    <div>
                        <label class="sr-only" for="course-sort">Sort</label>
                        <select id="course-sort" v-model="form.sort" :class="inputCls" @change="apply">
                            <option value="">Recommended</option>
                            <option value="newest">Newest</option>
                            <option value="price_low">Price: low to high</option>
                            <option value="price_high">Price: high to low</option>
                        </select>
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" class="min-h-[48px] flex-1 rounded-xl bg-primary px-5 text-sm font-bold text-white hover:bg-primary-dark">Filter</button>
                        <button type="button" class="min-h-[48px] rounded-xl border border-line px-4 text-sm font-semibold text-heading hover:border-primary" @click="clear">Clear</button>
                    </div>
                </form>

                <div v-if="courses.data.length" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    <CourseCard v-for="course in courses.data" :key="course.id" :course="course" />
                </div>
                <div v-else class="rounded-3xl border border-dashed border-line bg-white px-6 py-14 text-center">
                    <h2>No courses found</h2>
                    <p class="mx-auto mt-2 max-w-md text-sm">Try a different search or category — or start with a free mock test while new courses are published.</p>
                    <div class="mt-5 flex flex-wrap justify-center gap-3">
                        <button type="button" class="min-h-[48px] rounded-xl bg-primary px-5 text-sm font-bold text-white hover:bg-primary-dark" @click="clear">Clear filters</button>
                        <Link href="/mock-tests?free=1" class="inline-flex min-h-[48px] items-center rounded-xl border border-line bg-white px-5 text-sm font-bold text-primary">Free Mock Tests</Link>
                    </div>
                </div>

                <nav v-if="courses.links && courses.last_page > 1" class="mt-10 flex flex-wrap justify-center gap-2" aria-label="Courses pages">
                    <template v-for="(link, i) in courses.links" :key="i">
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
