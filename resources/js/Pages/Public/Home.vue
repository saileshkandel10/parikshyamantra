<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import Seo from '@/Components/Seo.vue';
import Reveal from '@/Components/Home/Reveal.vue';
import SectionHeading from '@/Components/Home/SectionHeading.vue';
import CourseCard from '@/Components/Home/CourseCard.vue';
import TestCard from '@/Components/Home/TestCard.vue';
import CategoryIcon from '@/Components/Home/CategoryIcon.vue';
import HeroIllustration from '@/Components/Home/HeroIllustration.vue';

const props = defineProps({
    banners: { type: Array, default: () => [] },
    examCategories: { type: Array, default: () => [] },
    popularCourses: { type: Array, default: () => [] },
    freeTests: { type: Array, default: () => [] },
    liveClasses: { type: Object, default: () => ({ upcoming: [], recorded: [] }) },
    latestMaterials: { type: Array, default: () => [] },
    latestArticles: { type: Array, default: () => [] },
    currentAffairs: { type: Array, default: () => [] },
    latestNotices: { type: Array, default: () => [] },
    seo: { type: Object, default: () => ({}) },
});
const page = usePage();
const jsonLd = computed(() => ({
    '@context': 'https://schema.org',
    '@graph': [
        { '@type': 'Organization', name: 'ParikshyaMantra', slogan: 'Learn. Practice. Achieve.',
          url: props.seo?.canonical || '/', description: props.seo?.description || undefined },
        { '@type': 'WebSite', name: 'ParikshyaMantra', url: props.seo?.canonical || '/',
          potentialAction: { '@type': 'SearchAction',
              target: { '@type': 'EntryPoint', urlTemplate: `${(props.seo?.canonical || '').replace(/\/$/, '')}/search?q={search_term_string}` },
              'query-input': 'required name=search_term_string' } },
    ],
}));

// Hero search
const heroQuery = ref('');
function heroSearch() {
    const q = heroQuery.value.trim();
    router.get('/search', q ? { q } : {});
}

// Promo banner slider (admin-managed DB banners)
const slide = ref(0); let timer = null; let touchX = null;
const current = computed(() => props.banners[slide.value] || null);
function go(i) { if (props.banners.length) slide.value = (i + props.banners.length) % props.banners.length; restart(); }
function restart() { clearInterval(timer); if (props.banners.length > 1) timer = setInterval(() => { slide.value = (slide.value + 1) % props.banners.length; }, 5000); }
onMounted(restart); onBeforeUnmount(() => clearInterval(timer));
function onTouchStart(e) { touchX = e.changedTouches[0].clientX; }
function onTouchEnd(e) { if (touchX === null) return; const dx = e.changedTouches[0].clientX - touchX;
    if (Math.abs(dx) > 40) go(slide.value + (dx < 0 ? 1 : -1)); touchX = null; }

// Live classes tabs
const liveTab = ref('upcoming');
const liveList = computed(() => props.liveClasses[liveTab.value] || []);
function fmtDateTime(iso) {
    if (!iso) return '';
    return new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Kathmandu', weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }).format(new Date(iso));
}
function fmtDate(iso) {
    if (!iso) return '';
    return new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Kathmandu', day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(iso));
}

// Latest updates tabs
const updateTab = ref('notices');
const noticeLabel = (t) => ({ vacancy: 'Vacancy', result: 'Result', admit_card: 'Admit Card', announcement: 'Announcement', notice: 'Notice' }[t] || 'Notice');

// App waitlist
const waitlist = useForm({ email: '' });
function submitWaitlist() {
    waitlist.post('/app-waitlist', { preserveScroll: true, onSuccess: () => waitlist.reset() });
}

const mockCards = [
    { icon: 'spark', title: 'Daily Free Quiz', text: 'Short daily practice to build your streak.', href: '/mock-tests?type=daily&free=1' },
    { icon: 'landmark', title: 'Loksewa Mock Tests', text: 'Full-pattern Loksewa Aayog practice sets.', href: '/mock-tests?category=government-loksewa' },
    { icon: 'book', title: 'Subject-Wise Tests', text: 'GK, IQ, English, Nepali and subject drills.', href: '/mock-tests?type=subject' },
    { icon: 'file', title: 'Previous-Year Questions', text: 'Real past-paper style question sets.', href: '/mock-tests?type=previous_year' },
    { icon: 'target', title: 'Full-Length Examinations', text: 'Timed, exam-hall style complete tests.', href: '/mock-tests?type=full_length' },
];
const whyCards = [
    { icon: 'users', title: 'Experienced Instructors', text: 'Learn from verified teachers who specialise in Nepal\'s competitive examinations.' },
    { icon: 'wallet', title: 'Affordable Courses', text: 'Quality preparation at prices designed for Nepali students, with free options to start.' },
    { icon: 'target', title: 'Practice-Oriented Learning', text: 'Mock tests, previous-year questions and daily quizzes built into every path.' },
    { icon: 'refresh', title: 'Updated Study Materials', text: 'Current affairs, notes and resources refreshed for the latest syllabus and notices.' },
    { icon: 'chart', title: 'Performance Analytics', text: 'Subject and topic accuracy, weak-topic detection and a personalised study planner.' },
    { icon: 'globe', title: 'Nepali & English Support', text: 'Study in Nepali Unicode, English, or both — switch language whenever you like.' },
];
const materialCards = [
    { icon: 'book', title: 'Free Notes', href: '/resources?access_level=free' },
    { icon: 'award', title: 'Premium Notes', href: '/resources?access_level=paid' },
    { icon: 'globe', title: 'Current Affairs', href: '/current-affairs' },
    { icon: 'spark', title: 'General Knowledge', href: '/resources?search=General%20Knowledge' },
    { icon: 'compass', title: 'IQ & Reasoning', href: '/resources?search=IQ' },
    { icon: 'file', title: 'Previous-Year Questions', href: '/mock-tests?type=previous_year' },
    { icon: 'file', title: 'PDF Downloads', href: '/resources?material_type=pdf' },
];
const demoStories = [
    { category: 'Loksewa Aayog', achievement: 'Success story placeholder', text: 'Verified student success stories will appear here once results are confirmed.' },
    { category: 'Banking Exams', achievement: 'Success story placeholder', text: 'We publish only real, verified achievements — no invented results or statistics.' },
    { category: 'Entrance Exams', achievement: 'Success story placeholder', text: 'Share your result with us after your exam and your story could be featured here.' },
];
</script>

<template>
    <Seo :seo="seo" :json-ld="jsonLd" />
    <PublicLayout>
        <!-- ============ HERO ============ -->
        <section class="relative overflow-hidden bg-navy text-white">
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <div class="absolute inset-0 bg-gradient-to-br from-navy via-navy-soft to-primary-dark" />
                <div class="absolute -right-24 -top-24 h-96 w-96 rounded-full bg-accent/15 blur-3xl" />
                <div class="absolute -left-32 bottom-0 h-80 w-80 rounded-full bg-primary/40 blur-3xl" />
                <svg class="absolute inset-0 h-full w-full opacity-[0.07]" aria-hidden="true">
                    <defs><pattern id="hero-dots" width="26" height="26" patternUnits="userSpaceOnUse"><circle cx="2" cy="2" r="1.6" fill="#fff" /></pattern></defs>
                    <rect width="100%" height="100%" fill="url(#hero-dots)" />
                </svg>
            </div>
            <div class="relative mx-auto grid w-full max-w-7xl items-center gap-10 px-4 pb-14 pt-12 sm:px-6 lg:grid-cols-2 lg:px-8 lg:pb-20 lg:pt-16">
                <div>
                    <p class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3.5 py-1.5 text-[13px] font-semibold text-primary-light">
                        <span class="h-2 w-2 rounded-full bg-accent" aria-hidden="true" />
                        Learn. Practice. Achieve.
                    </p>
                    <h1 class="mt-5 text-[clamp(34px,5.2vw,56px)] font-extrabold leading-[1.12] text-white">
                        अब तयारी स्मार्ट,<br /><span class="text-accent">सफलता निश्चित!</span>
                    </h1>
                    <p class="mt-4 max-w-xl text-[16.5px] leading-relaxed text-primary-light">
                        Nepal's all-in-one platform for Loksewa, banking, teaching, security, health and
                        entrance examinations — structured courses, live classes, free mock tests and
                        smart analytics, in Nepali and English.
                    </p>
                    <form class="mt-7 flex max-w-xl items-center gap-2 rounded-2xl bg-white p-1.5 shadow-xl" role="search" @submit.prevent="heroSearch">
                        <label class="sr-only" for="hero-search">Search examinations, courses and mock tests</label>
                        <svg class="ml-2.5 h-5 w-5 shrink-0 text-body" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true">
                            <circle cx="11" cy="11" r="7" /><path d="m20 20-3.8-3.8" stroke-linecap="round" />
                        </svg>
                        <input id="hero-search" v-model="heroQuery" type="search"
                            placeholder="कुन परीक्षाको तयारी गर्दै हुनुहुन्छ?"
                            class="min-h-[48px] min-w-0 flex-1 bg-transparent text-[15.5px] text-heading outline-none placeholder:text-body" />
                        <button type="submit" class="min-h-[48px] shrink-0 rounded-xl bg-primary px-5 text-sm font-bold text-white transition hover:bg-primary-dark">Search</button>
                    </form>
                    <div class="mt-5 flex flex-wrap gap-3">
                        <Link href="/courses" class="inline-flex min-h-[52px] items-center gap-2 rounded-xl bg-accent px-6 text-[15px] font-bold text-navy shadow-lg transition hover:-translate-y-0.5 hover:bg-amber-400">
                            Explore Courses
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        </Link>
                        <Link href="/mock-tests?free=1" class="inline-flex min-h-[52px] items-center rounded-xl border border-white/35 bg-white/5 px-6 text-[15px] font-bold text-white transition hover:-translate-y-0.5 hover:bg-white/15">
                            Start Free Mock Test
                        </Link>
                    </div>
                    <ul class="mt-7 flex flex-wrap gap-2 text-[13px] font-semibold text-primary-light">
                        <li class="rounded-full bg-white/10 px-3 py-1.5">Nepali + English</li>
                        <li class="rounded-full bg-white/10 px-3 py-1.5">Free mock tests</li>
                        <li class="rounded-full bg-white/10 px-3 py-1.5">Live classes</li>
                        <li class="rounded-full bg-white/10 px-3 py-1.5">Performance analytics</li>
                    </ul>
                </div>
                <div class="relative mx-auto w-full max-w-[560px]">
                    <HeroIllustration />
                    <p class="mt-1 text-center text-[12px] text-primary-light/70">Illustrative artwork — live classes, mock tests and current affairs in one place.</p>
                </div>
            </div>
        </section>

        <!-- Promo banner slider (admin-managed) -->
        <section v-if="current" class="bg-surface" aria-label="Announcements">
            <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8"
                @touchstart.passive="onTouchStart" @touchend.passive="onTouchEnd">
                <div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-primary to-navy text-white shadow-lg">
                    <img v-if="current.image_url" :src="current.image_url" :alt="current.image_alt || current.title_en || ''"
                        loading="lazy" class="absolute inset-0 h-full w-full object-cover opacity-35" />
                    <div class="relative flex flex-wrap items-center justify-between gap-4 px-6 py-7 sm:px-10">
                        <div class="max-w-2xl">
                            <h2 class="text-white">{{ current.title_en }}</h2>
                            <p v-if="current.subtitle_en" class="mt-1.5 text-primary-light">{{ current.subtitle_en }}</p>
                        </div>
                        <Link v-if="current.link_url" :href="current.link_url"
                            class="inline-flex min-h-[48px] items-center rounded-xl bg-accent px-5 text-sm font-bold text-navy transition hover:bg-amber-400">
                            {{ current.button_label_en || 'Learn more' }}
                        </Link>
                    </div>
                </div>
                <div v-if="banners.length > 1" class="mt-3 flex justify-center gap-2">
                    <button v-for="(b, i) in banners" :key="b.id" type="button"
                        class="h-2.5 rounded-full transition-all" :class="i === slide ? 'w-8 bg-primary' : 'w-2.5 bg-line'"
                        :aria-label="`Go to banner ${i + 1}`" :aria-current="i === slide" @click="go(i)" />
                </div>
            </div>
        </section>

        <!-- ============ EXAM CATEGORIES ============ -->
        <section class="bg-surface">
            <div class="mx-auto w-full max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
                <Reveal>
                    <SectionHeading eyebrow="Exam Categories" title="Choose Your Examination"
                        subtitle="Preparation paths for Nepal's most competitive examinations."
                        link-href="/examinations" link-label="All examinations" />
                </Reveal>
                <Reveal>
                    <div class="scrollbar-hide -mx-4 flex snap-x gap-4 overflow-x-auto px-4 pb-2 sm:mx-0 sm:px-0 lg:grid lg:grid-cols-4 lg:overflow-visible xl:grid-cols-5">
                        <article v-for="cat in examCategories" :key="cat.key"
                            class="group flex w-[240px] shrink-0 snap-start flex-col rounded-2xl border border-line bg-white p-5 shadow-sm transition duration-300 hover:-translate-y-1 hover:border-primary/40 hover:shadow-lg lg:w-auto">
                            <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-primary-light text-primary transition group-hover:bg-primary group-hover:text-white">
                                <CategoryIcon :name="cat.icon" class="h-6 w-6" />
                            </span>
                            <h3 class="mt-3.5">{{ cat.title_en }}</h3>
                            <p class="text-[13px] font-medium text-body">{{ cat.title_ne }}</p>
                            <p class="mt-1.5 flex-1 text-sm leading-relaxed">{{ cat.description }}</p>
                            <p v-if="cat.count" class="mt-2 text-[13px] font-semibold text-primary">{{ cat.count }} courses & tests</p>
                            <div class="mt-3.5 flex items-center gap-4 border-t border-line pt-3.5 text-sm font-bold">
                                <Link :href="cat.href" class="inline-flex min-h-[36px] items-center gap-1 text-primary hover:text-primary-dark">
                                    Explore
                                    <svg class="h-3.5 w-3.5 transition-transform group-hover:translate-x-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                </Link>
                                <Link :href="cat.tests_href" class="inline-flex min-h-[36px] items-center text-body hover:text-primary">Mock tests</Link>
                            </div>
                        </article>
                    </div>
                </Reveal>
            </div>
        </section>

        <!-- ============ POPULAR COURSES ============ -->
        <section class="bg-white">
            <div class="mx-auto w-full max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
                <Reveal>
                    <SectionHeading eyebrow="Popular Courses" title="Learn From Verified Teachers"
                        subtitle="Structured courses with lessons, assignments, live classes and certificates."
                        link-href="/courses" link-label="All courses" />
                </Reveal>
                <Reveal v-if="popularCourses.length">
                    <div class="scrollbar-hide -mx-4 flex snap-x gap-5 overflow-x-auto px-4 pb-2 sm:mx-0 sm:px-0">
                        <div v-for="course in popularCourses" :key="course.id" class="w-[300px] shrink-0 snap-start sm:w-[330px]">
                            <CourseCard :course="course" />
                        </div>
                    </div>
                </Reveal>
                <div v-else class="rounded-3xl border border-dashed border-line bg-surface px-6 py-12 text-center">
                    <h3>Courses are being prepared</h3>
                    <p class="mx-auto mt-2 max-w-md text-sm">New courses from verified teachers are on the way. Meanwhile, explore test packages and free mock tests.</p>
                    <div class="mt-5 flex flex-wrap justify-center gap-3">
                        <Link href="/packages" class="inline-flex min-h-[48px] items-center rounded-xl bg-primary px-5 text-sm font-bold text-white hover:bg-primary-dark">Browse Packages</Link>
                        <Link href="/mock-tests?free=1" class="inline-flex min-h-[48px] items-center rounded-xl border border-line bg-white px-5 text-sm font-bold text-primary">Free Mock Tests</Link>
                    </div>
                </div>
            </div>
        </section>

        <!-- ============ LIVE CLASSES ============ -->
        <section class="bg-navy">
            <div class="mx-auto w-full max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
                <Reveal>
                    <SectionHeading dark eyebrow="Live Classes" title="Learn Live, Ask Directly"
                        subtitle="Join scheduled classes with your teachers, or catch up with recordings." />
                </Reveal>
                <div class="mb-6 inline-flex rounded-xl bg-white/10 p-1" role="tablist" aria-label="Live class tabs">
                    <button v-for="tab in [{k:'upcoming',l:'Upcoming'},{k:'recorded',l:'Recorded'}]" :key="tab.k" type="button" role="tab"
                        :aria-selected="liveTab === tab.k"
                        class="min-h-[44px] rounded-lg px-5 text-sm font-bold transition"
                        :class="liveTab === tab.k ? 'bg-accent text-navy' : 'text-white hover:bg-white/10'"
                        @click="liveTab = tab.k">{{ tab.l }}</button>
                </div>
                <div v-if="liveList.length" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    <article v-for="live in liveList" :key="live.id"
                        class="flex flex-col rounded-2xl bg-white p-5 shadow-lg transition duration-300 hover:-translate-y-1">
                        <div class="flex items-center gap-2">
                            <span v-if="live.is_live" class="inline-flex items-center gap-1.5 rounded-full bg-red-600 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-white">
                                <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-white" aria-hidden="true" /> Live
                            </span>
                            <span v-else-if="liveTab === 'recorded'" class="rounded-full bg-primary-light px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-primary-dark">Recording</span>
                            <span v-else class="rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-amber-800">Upcoming</span>
                            <span class="text-[13px] font-medium text-body">{{ fmtDateTime(live.starts_at) }}</span>
                        </div>
                        <h3 class="mt-3 line-clamp-2">{{ live.title_en }}</h3>
                        <p v-if="live.course_title" class="mt-1 line-clamp-1 text-sm">{{ live.course_title }}</p>
                        <p v-if="live.teacher" class="mt-3 flex items-center gap-2 text-sm font-medium text-body">
                            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-primary-light text-[11px] font-bold text-primary-dark">
                                {{ live.teacher.split(/\s+/).slice(0,2).map(w=>w[0]).join('').toUpperCase() }}
                            </span>{{ live.teacher }}
                        </p>
                        <div class="mt-auto pt-4">
                            <Link :href="liveTab === 'recorded' ? live.recording_href : live.join_href"
                                class="flex min-h-[48px] items-center justify-center rounded-xl text-sm font-bold transition"
                                :class="live.is_live ? 'bg-red-600 text-white hover:bg-red-700' : 'bg-primary text-white hover:bg-primary-dark'">
                                {{ liveTab === 'recorded' ? 'Watch Recording' : 'Join Class' }}
                            </Link>
                            <p class="mt-2 text-center text-[12px] text-body">For enrolled students — login required.</p>
                        </div>
                    </article>
                </div>
                <div v-else class="rounded-3xl border border-white/15 bg-white/5 px-6 py-12 text-center">
                    <h3 class="text-white">{{ liveTab === 'upcoming' ? 'No live classes scheduled right now' : 'No recordings yet' }}</h3>
                    <p class="mx-auto mt-2 max-w-md text-sm text-primary-light">
                        Live classes appear here when teachers schedule them inside their courses.
                    </p>
                    <Link href="/courses" class="mt-5 inline-flex min-h-[48px] items-center rounded-xl bg-accent px-5 text-sm font-bold text-navy hover:bg-amber-400">Explore Courses</Link>
                </div>
            </div>
        </section>

        <!-- ============ FREE MOCK TESTS ============ -->
        <section class="bg-surface">
            <div class="mx-auto w-full max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
                <Reveal>
                    <SectionHeading eyebrow="Free Mock Tests" title="Practice Like the Real Exam"
                        subtitle="Timed tests with instant results, subject analysis and weak-topic detection."
                        link-href="/mock-tests" link-label="All mock tests" />
                </Reveal>
                <Reveal>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                        <Link v-for="card in mockCards" :key="card.title" :href="card.href"
                            class="group rounded-2xl border border-line bg-white p-5 shadow-sm transition duration-300 hover:-translate-y-1 hover:border-accent hover:shadow-lg">
                            <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-amber-100 text-accent-dark transition group-hover:bg-accent group-hover:text-navy">
                                <CategoryIcon :name="card.icon" class="h-5.5 w-5.5 h-[22px] w-[22px]" />
                            </span>
                            <h3 class="mt-3 text-[16px]">{{ card.title }}</h3>
                            <p class="mt-1 text-sm leading-relaxed">{{ card.text }}</p>
                            <span class="mt-3 inline-flex items-center gap-1 text-sm font-bold text-primary">Start
                                <svg class="h-3.5 w-3.5 transition-transform group-hover:translate-x-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                            </span>
                        </Link>
                    </div>
                </Reveal>
                <div v-if="freeTests.length" class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    <TestCard v-for="test in freeTests" :key="test.id" :test="test" />
                </div>
            </div>
        </section>

        <!-- ============ WHY CHOOSE ============ -->
        <section class="bg-white">
            <div class="mx-auto w-full max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
                <Reveal>
                    <SectionHeading eyebrow="Why ParikshyaMantra" title="Built for Nepal's Exam Aspirants" />
                </Reveal>
                <Reveal>
                    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        <article v-for="card in whyCards" :key="card.title"
                            class="rounded-2xl border border-line bg-surface p-6 transition duration-300 hover:-translate-y-1 hover:bg-white hover:shadow-lg">
                            <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-primary text-white">
                                <CategoryIcon :name="card.icon" class="h-6 w-6" />
                            </span>
                            <h3 class="mt-4">{{ card.title }}</h3>
                            <p class="mt-1.5 text-sm leading-relaxed">{{ card.text }}</p>
                        </article>
                    </div>
                </Reveal>
            </div>
        </section>

        <!-- ============ RESULTS / SUCCESS STORIES (demo placeholders) ============ -->
        <section class="bg-surface">
            <div class="mx-auto w-full max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
                <Reveal>
                    <SectionHeading eyebrow="Results & Success Stories" title="Your Story Could Be Next"
                        subtitle="Demo placeholders shown below — verified success stories will replace them as results are confirmed." />
                </Reveal>
                <Reveal>
                    <div class="grid gap-5 md:grid-cols-3">
                        <article v-for="(story, i) in demoStories" :key="i"
                            class="relative rounded-2xl border border-line bg-white p-6 shadow-sm">
                            <span class="absolute right-4 top-4 rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-amber-800">Demo placeholder</span>
                            <span class="flex h-14 w-14 items-center justify-center rounded-full bg-primary-light text-lg font-extrabold text-primary-dark" aria-hidden="true">DS</span>
                            <h3 class="mt-4">Demo Student</h3>
                            <p class="text-sm font-semibold text-primary">{{ story.category }}</p>
                            <p class="mt-1 text-sm font-medium text-body">{{ story.achievement }}</p>
                            <p class="mt-3 text-sm leading-relaxed">“{{ story.text }}”</p>
                            <Link href="/register" class="mt-4 inline-flex min-h-[40px] items-center gap-1 text-sm font-bold text-primary hover:text-primary-dark">
                                Start your preparation
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                            </Link>
                        </article>
                    </div>
                </Reveal>
            </div>
        </section>

        <!-- ============ STUDY MATERIALS ============ -->
        <section class="bg-white">
            <div class="mx-auto w-full max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
                <Reveal>
                    <SectionHeading eyebrow="Study Materials" title="Notes, PDFs & Current Affairs"
                        subtitle="Free and premium resources mapped to your examination and syllabus."
                        link-href="/resources" link-label="All resources" />
                </Reveal>
                <Reveal>
                    <div class="scrollbar-hide -mx-4 flex gap-3 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0">
                        <Link v-for="card in materialCards" :key="card.title" :href="card.href"
                            class="inline-flex min-h-[52px] shrink-0 items-center gap-2.5 rounded-2xl border border-line bg-surface px-4 text-[15px] font-semibold text-heading transition hover:-translate-y-0.5 hover:border-primary hover:text-primary">
                            <CategoryIcon :name="card.icon" class="h-5 w-5 text-primary" />{{ card.title }}
                        </Link>
                    </div>
                </Reveal>
                <div v-if="latestMaterials.length" class="mt-7 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    <article v-for="m in latestMaterials" :key="m.id"
                        class="flex flex-col rounded-2xl border border-line bg-white p-5 shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-lg">
                        <div class="flex items-center gap-2">
                            <span class="rounded-full bg-primary-light px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-primary-dark">{{ (m.material_type || 'resource').toUpperCase() }}</span>
                            <span v-if="m.access_level === 'free'" class="rounded-full bg-emerald-100 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-emerald-800">Free</span>
                            <span v-else class="rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-amber-800 capitalize">{{ m.access_level }}</span>
                        </div>
                        <h3 class="mt-3 line-clamp-2">{{ m.title_en }}</h3>
                        <p v-if="m.title_ne" class="mt-0.5 line-clamp-1 text-[13px]">{{ m.title_ne }}</p>
                        <p v-if="m.category" class="mt-2 text-[13px] font-medium text-body">{{ m.category.name_en }}</p>
                        <div class="mt-auto pt-4">
                            <Link :href="m.href" class="inline-flex min-h-[44px] items-center gap-1 text-sm font-bold text-primary hover:text-primary-dark">
                                View resource
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                            </Link>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <!-- ============ BECOME AN INSTRUCTOR ============ -->
        <section class="relative overflow-hidden bg-navy">
            <div class="pointer-events-none absolute -right-20 -top-20 h-72 w-72 rounded-full bg-accent/20 blur-3xl" aria-hidden="true" />
            <div class="relative mx-auto grid w-full max-w-7xl items-center gap-8 px-4 py-14 sm:px-6 lg:grid-cols-[1.3fr_1fr] lg:px-8">
                <Reveal>
                    <p class="text-[13px] font-bold uppercase tracking-[0.14em] text-accent">Become an Instructor</p>
                    <h2 class="mt-2 text-white">Share Your Knowledge. Inspire Nepal.</h2>
                    <p class="mt-3 max-w-xl text-[15.5px] leading-relaxed text-primary-light">
                        Teach Loksewa, banking, entrance and professional-exam aspirants across Nepal.
                        Build courses, run live classes, publish mock tests and track your students' progress —
                        with transparent earnings and payouts.
                    </p>
                    <div class="mt-6 flex flex-wrap gap-3">
                        <Link href="/applications/teacher" class="inline-flex min-h-[52px] items-center rounded-xl bg-accent px-6 text-[15px] font-bold text-navy transition hover:-translate-y-0.5 hover:bg-amber-400">
                            Become an Instructor
                        </Link>
                        <Link href="/page/about" class="inline-flex min-h-[52px] items-center rounded-xl border border-white/35 px-6 text-[15px] font-bold text-white transition hover:bg-white/10">
                            About ParikshyaMantra
                        </Link>
                    </div>
                </Reveal>
                <Reveal>
                    <ul class="space-y-3">
                        <li v-for="benefit in ['Your own course and mock-test studio', 'Live classes with enrolled students', 'Transparent commission and payout requests', 'Student analytics and assignment grading']" :key="benefit"
                            class="flex items-start gap-3 rounded-2xl bg-white/5 px-4 py-3.5 text-[15px] font-medium text-white">
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-accent text-navy">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                            </span>{{ benefit }}
                        </li>
                    </ul>
                </Reveal>
            </div>
        </section>

        <!-- ============ LATEST UPDATES ============ -->
        <section class="bg-surface">
            <div class="mx-auto w-full max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
                <Reveal>
                    <SectionHeading eyebrow="Latest Updates" title="Vacancies, Notices & Results"
                        subtitle="Government vacancy announcements, examination notices, admit cards and results."
                        link-href="/notices" link-label="All notices" />
                </Reveal>
                <div class="mb-6 inline-flex rounded-xl border border-line bg-white p-1" role="tablist" aria-label="Updates tabs">
                    <button v-for="tab in [{k:'notices',l:'Notices & Vacancies'},{k:'affairs',l:'Current Affairs'}]" :key="tab.k" type="button" role="tab"
                        :aria-selected="updateTab === tab.k"
                        class="min-h-[44px] rounded-lg px-4 text-sm font-bold transition sm:px-5"
                        :class="updateTab === tab.k ? 'bg-primary text-white' : 'text-heading hover:bg-surface'"
                        @click="updateTab = tab.k">{{ tab.l }}</button>
                </div>
                <div v-if="updateTab === 'notices'">
                    <div v-if="latestNotices.length" class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                        <article v-for="n in latestNotices" :key="n.id" class="rounded-2xl border border-line bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                            <div class="flex items-center gap-2">
                                <span class="rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-amber-800">{{ noticeLabel(n.type) }}</span>
                                <span class="text-[13px] text-body">{{ fmtDate(n.published_at) }}</span>
                            </div>
                            <h3 class="mt-2.5 line-clamp-2 text-[16px]">{{ n.title_en }}</h3>
                            <Link :href="`/notices/${n.slug}`" class="mt-3 inline-flex min-h-[40px] items-center gap-1 text-sm font-bold text-primary hover:text-primary-dark">Read notice
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                            </Link>
                        </article>
                    </div>
                    <p v-else class="rounded-2xl border border-dashed border-line bg-white px-6 py-10 text-center text-sm">No public notices yet — new vacancy and examination notices will appear here.</p>
                </div>
                <div v-else>
                    <div v-if="currentAffairs.length" class="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                        <article v-for="a in currentAffairs" :key="a.id" class="rounded-2xl border border-line bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                            <span class="text-[13px] font-semibold text-accent-dark">{{ fmtDate(a.affairs_date || a.published_at) }}</span>
                            <h3 class="mt-2 line-clamp-3 text-[16px]">{{ a.title_en }}</h3>
                            <Link :href="`/current-affairs/${a.slug}`" class="mt-3 inline-flex min-h-[40px] items-center gap-1 text-sm font-bold text-primary hover:text-primary-dark">Read more
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                            </Link>
                        </article>
                    </div>
                    <p v-else class="rounded-2xl border border-dashed border-line bg-white px-6 py-10 text-center text-sm">Current affairs updates will appear here.</p>
                </div>
                <div v-if="latestArticles.length" class="mt-10">
                    <h3 class="mb-4">From the Blog</h3>
                    <div class="grid gap-4 md:grid-cols-3">
                        <article v-for="a in latestArticles" :key="a.id" class="rounded-2xl border border-line bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                            <span class="text-[13px] text-body">{{ fmtDate(a.published_at) }}</span>
                            <h3 class="mt-1.5 line-clamp-2 text-[16px]">{{ a.title_en }}</h3>
                            <p v-if="a.excerpt_en" class="mt-1.5 line-clamp-2 text-sm">{{ a.excerpt_en }}</p>
                            <Link :href="`/blog/${a.slug}`" class="mt-3 inline-flex min-h-[40px] items-center gap-1 text-sm font-bold text-primary hover:text-primary-dark">Read article
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                            </Link>
                        </article>
                    </div>
                </div>
            </div>
        </section>

        <!-- ============ APP PROMOTION ============ -->
        <section class="bg-white">
            <div class="mx-auto grid w-full max-w-7xl items-center gap-10 px-4 py-14 sm:px-6 lg:grid-cols-2 lg:px-8">
                <Reveal>
                    <p class="text-[13px] font-bold uppercase tracking-[0.14em] text-accent-dark">Mobile App — Coming Soon</p>
                    <h2 class="mt-2">ParikshyaMantra in Your Pocket</h2>
                    <p class="mt-3 max-w-lg text-[15.5px] leading-relaxed">
                        Our mobile app is in development: daily quizzes, offline notes, mock tests and
                        study reminders wherever you are. Join the waitlist and we will email you at launch.
                    </p>
                    <ul class="mt-5 grid max-w-lg gap-2.5 text-[15px] font-medium text-heading sm:grid-cols-2">
                        <li v-for="f in ['Daily free quiz', 'Offline study notes', 'Mock tests on mobile', 'Exam-date reminders']" :key="f" class="flex items-center gap-2">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-primary-light text-primary-dark">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                            </span>{{ f }}
                        </li>
                    </ul>
                    <form class="mt-6 flex max-w-lg items-start gap-2" @submit.prevent="submitWaitlist">
                        <div class="min-w-0 flex-1">
                            <label class="sr-only" for="waitlist-email">Email address for app launch notification</label>
                            <input id="waitlist-email" v-model="waitlist.email" type="email" required placeholder="Your email address"
                                class="min-h-[52px] w-full rounded-xl border border-line bg-surface px-4 text-[15px] text-heading outline-none focus:border-primary" />
                            <p v-if="waitlist.errors.email" class="mt-1.5 text-sm font-medium text-red-700">{{ waitlist.errors.email }}</p>
                        </div>
                        <button type="submit" :disabled="waitlist.processing"
                            class="min-h-[52px] shrink-0 rounded-xl bg-primary px-5 text-sm font-bold text-white transition hover:bg-primary-dark disabled:opacity-60">
                            Notify Me
                        </button>
                    </form>
                </Reveal>
                <Reveal>
                    <div class="relative mx-auto w-[260px]" aria-hidden="true">
                        <div class="rounded-[2.2rem] border-[10px] border-navy bg-surface shadow-2xl">
                            <div class="rounded-[1.6rem] bg-gradient-to-b from-navy to-primary px-5 pb-6 pt-5 text-white">
                                <p class="text-[11px] font-bold uppercase tracking-widest text-accent">ParikshyaMantra</p>
                                <p class="mt-2 text-lg font-extrabold leading-snug">अब तयारी स्मार्ट,<br />सफलता निश्चित!</p>
                                <div class="mt-4 rounded-xl bg-white/12 bg-white/10 px-3.5 py-3 text-[13px] font-semibold">Daily Quiz · 10 questions</div>
                                <div class="mt-2.5 rounded-xl bg-white px-3.5 py-3 text-[13px] font-bold text-navy">Loksewa Mock Test</div>
                                <div class="mt-2.5 rounded-xl bg-white/10 px-3.5 py-3 text-[13px] font-semibold">Current Affairs</div>
                                <div class="mt-4 h-2 overflow-hidden rounded-full bg-white/20"><div class="h-full w-2/3 rounded-full bg-accent" /></div>
                                <p class="mt-1.5 text-[11px] text-primary-light">Study plan progress</p>
                            </div>
                        </div>
                        <span class="absolute -right-4 top-6 rotate-6 rounded-full bg-accent px-3 py-1.5 text-[12px] font-extrabold uppercase tracking-wide text-navy shadow-lg">Coming Soon</span>
                    </div>
                </Reveal>
            </div>
        </section>
    </PublicLayout>
</template>
