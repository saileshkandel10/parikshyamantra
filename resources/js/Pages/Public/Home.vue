<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Seo from '@/Components/Seo.vue';
const props = defineProps({ banners: { type: Array, default: () => [] }, seo: Object,
    latestArticles: { type: Array, default: () => [] }, latestNotices: { type: Array, default: () => [] } });
const slide = ref(0); let timer = null; let touchX = null;
const current = computed(() => props.banners[slide.value] || null);
function go(i) { slide.value = (i + props.banners.length) % props.banners.length; restart(); }
function restart() { clearInterval(timer); if (props.banners.length > 1) timer = setInterval(() => { slide.value = (slide.value + 1) % props.banners.length; }, 5000); }
onMounted(restart); onBeforeUnmount(() => clearInterval(timer));
function onTouchStart(e) { touchX = e.changedTouches[0].clientX; }
function onTouchEnd(e) { if (touchX === null) return; const dx = e.changedTouches[0].clientX - touchX;
    if (Math.abs(dx) > 40) go(slide.value + (dx < 0 ? 1 : -1)); touchX = null; }
import PublicLayout from '@/Layouts/PublicLayout.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppAlert from '@/Components/AppAlert.vue';

// Exam coverage is described in prose only in Phase 1. Categories become
// database-driven records in a later phase — nothing here is a data model.
const coverage = [
    'Government & Loksewa',
    'Banking',
    'Security forces',
    'Teaching',
    'Health',
    'NGO / INGO',
    'Private sector',
    'Entrance',
    'School',
    'Professional',
];

const audiences = [
    {
        title: 'Students',
        text: 'Practise with structured mock exams, learn from verified teachers, and track your preparation in one place.',
        href: '/register',
        linkLabel: 'Create a student account',
    },
    {
        title: 'Teachers',
        text: 'Internal and external verified teachers will publish courses, question sets and live guidance for their students.',
        href: '/applications/teacher',
        linkLabel: 'Apply as a teacher',
    },
    {
        title: 'Institutions & consultancies',
        text: 'Run your own examinations and preparation programs with isolated data and your own student groups.',
        href: '/applications/institution',
        linkLabel: 'Register your institution',
    },
];

const steps = [
    { title: 'Choose your exam', text: 'Find preparation for the examination you are targeting, from Loksewa to entrance tests.' },
    { title: 'Learn & practise', text: 'Study with courses and materials, then test yourself under real exam conditions.' },
    { title: 'Review & improve', text: 'See exactly where you stand, revisit weak topics, and walk in prepared.' },
];
</script>

<template>
    <Seo :seo="seo" />

    <PublicLayout>
        <!-- Hero: DB banner slider when banners exist, else fallback hero -->
        <section v-if="current" class="relative overflow-hidden bg-gradient-to-br from-primary via-primary-dark to-secondary text-white"
            @touchstart.passive="onTouchStart" @touchend.passive="onTouchEnd">
            <img v-if="current.image_url" :src="current.image_url" :alt="current.image_alt || ''"
                class="absolute inset-0 h-full w-full object-cover opacity-40" />
            <div class="relative mx-auto w-full max-w-7xl px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
                <AppBadge variant="accent" class="mb-4">परीक्षा मन्त्र — Nepal</AppBadge>
                <h1 class="max-w-3xl text-white">{{ current.title_en }}</h1>
                <p v-if="current.title_ne" class="mt-1 text-primary-light">{{ current.title_ne }}</p>
                <p v-if="current.subtitle_en" class="mt-4 max-w-2xl text-base text-primary-light sm:text-lg">{{ current.subtitle_en }}</p>
                <div v-if="current.link_url" class="mt-8">
                    <AppButton :href="current.link_url" variant="accent" size="lg">{{ current.button_label_en || 'Learn more' }}</AppButton>
                </div>
                <div v-if="banners.length > 1" class="mt-10 flex gap-2" role="tablist" aria-label="Banner slides">
                    <button v-for="(b, i) in banners" :key="b.id" type="button" role="tab" :aria-selected="i === slide"
                        class="h-2.5 rounded-full transition-all" :class="i === slide ? 'w-8 bg-white' : 'w-2.5 bg-white/50'"
                        :aria-label="`Slide ${i + 1}`" @click="go(i)" />
                </div>
            </div>
        </section>
        <section v-else class="bg-gradient-to-br from-primary via-primary-dark to-secondary text-white">
            <div class="mx-auto w-full max-w-7xl px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
                <AppBadge variant="accent" class="mb-4">परीक्षा मन्त्र — Nepal</AppBadge>
                <h1 class="max-w-3xl text-white">
                    Your mantra for exam success in Nepal
                </h1>
                <p class="mt-4 max-w-2xl text-base text-primary-light sm:text-lg">
                    ParikshyaMantra brings online examinations and learning together — for Loksewa, banking,
                    teaching, health, entrance and professional exams — with verified teachers and institutions
                    across Nepal.
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <AppButton href="/register" variant="accent" size="lg">Create free account</AppButton>
                    <AppButton href="#coverage" variant="outline" size="lg" class="!border-white/40 !bg-transparent !text-white hover:!border-white">Explore exam coverage</AppButton>
                    <AppButton href="/about" variant="outline" size="lg" class="!border-white/40 !bg-transparent !text-white hover:!border-white">
                        About the platform
                    </AppButton>
                </div>
            </div>
        </section>

        <!-- Coverage (prose only) -->
        <section id="coverage" class="mx-auto w-full max-w-7xl scroll-mt-24 px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
            <h2>Examinations we are building for</h2>
            <p class="mt-3 max-w-3xl">
                One platform for Nepal's major competitive and academic examinations. Exam categories will be
                managed from the database by the platform team — so new examinations can be added without
                changing code.
            </p>
            <ul class="mt-6 flex flex-wrap gap-2.5" aria-label="Exam coverage">
                <li
                    v-for="item in coverage"
                    :key="item"
                    class="rounded-full border border-line bg-surface px-4 py-2 text-sm font-semibold text-heading"
                >
                    {{ item }}
                </li>
            </ul>
        </section>

        <!-- Audiences -->
        <section class="bg-surface">
            <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
                <h2>Built for everyone in the exam journey</h2>
                <div class="mt-8 grid gap-5 md:grid-cols-3">
                    <AppCard v-for="audience in audiences" :key="audience.title">
                        <h3>{{ audience.title }}</h3>
                        <p class="mt-2 text-sm">{{ audience.text }}</p>
                        <Link
                            :href="audience.href"
                            class="mt-4 inline-flex min-h-[44px] items-center text-sm font-semibold text-primary hover:text-primary-dark"
                        >
                            {{ audience.linkLabel }} →
                        </Link>
                    </AppCard>
                </div>
            </div>
        </section>

        <!-- How it will work -->
        <section class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
            <h2>How ParikshyaMantra will work</h2>
            <ol class="mt-8 grid gap-5 md:grid-cols-3">
                <li v-for="(step, index) in steps" :key="step.title" class="rounded-2xl border border-line p-6">
                    <span class="flex h-10 w-10 items-center justify-center rounded-full bg-primary text-base font-bold text-white">
                        {{ index + 1 }}
                    </span>
                    <h3 class="mt-4">{{ step.title }}</h3>
                    <p class="mt-2 text-sm">{{ step.text }}</p>
                </li>
            </ol>

            <AppAlert variant="info" title="Accounts are open" class="mt-10">
                Students can register today, and teachers and institutions can apply for verified access.
                Examinations and courses are being built in upcoming phases — no exams are published yet.
            </AppAlert>
        </section>

        <section v-if="latestArticles.length || latestNotices.length" class="bg-surface">
            <div class="mx-auto grid w-full max-w-7xl gap-8 px-4 py-12 sm:px-6 md:grid-cols-2 lg:px-8">
                <div v-if="latestArticles.length">
                    <h2>Latest from the blog</h2>
                    <ul class="mt-4 space-y-3">
                        <li v-for="a in latestArticles" :key="a.id">
                            <Link :href="`/blog/${a.slug}`" class="font-semibold text-heading hover:text-primary">{{ a.title_en }}</Link>
                            <p v-if="a.excerpt_en" class="text-sm">{{ a.excerpt_en }}</p>
                        </li>
                    </ul>
                </div>
                <div v-if="latestNotices.length">
                    <h2>Latest notices</h2>
                    <ul class="mt-4 space-y-3">
                        <li v-for="n in latestNotices" :key="n.id">
                            <Link :href="`/notices/${n.slug}`" class="font-semibold text-heading hover:text-primary">{{ n.title_en }}</Link>
                            <p class="text-sm capitalize">{{ n.type.replace('_', ' ') }}</p>
                        </li>
                    </ul>
                </div>
            </div>
        </section>
    </PublicLayout>
</template>
