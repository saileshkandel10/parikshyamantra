<script setup>
import { computed, inject, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppLogo from '@/Components/AppLogo.vue';
import AppAlert from '@/Components/AppAlert.vue';
import AppIcon from '@/Components/AppIcon.vue';

const page = usePage();
const route = inject('route');
const mobileOpen = ref(false);
const openMega = ref(null);
const searchOpen = ref(false);
const searchQuery = ref('');
const searchInput = ref(null);
const userMenuOpen = ref(false);
const mobileSection = ref(null);
const scrolled = ref(false);

const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);
const authUser = computed(() => page.props.auth?.user);
const androidApkUrl = computed(() => page.props.androidApkUrl ?? null);
const dashboardHref = computed(() => authUser.value?.portals?.[0]?.href ?? '/profile');
const initials = computed(() => (authUser.value?.name || 'U').split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase());

function logout() { router.post(route('logout')); }
function submitSearch() {
    const q = searchQuery.value.trim();
    searchOpen.value = false;
    mobileOpen.value = false;
    router.get('/search', q ? { q } : {});
}
async function toggleSearch() {
    searchOpen.value = !searchOpen.value;
    if (searchOpen.value) { await nextTick(); searchInput.value?.focus(); }
}
function onKeydown(e) {
    if (e.key === 'Escape') { openMega.value = null; searchOpen.value = false; userMenuOpen.value = false; mobileOpen.value = false; }
}
function onScroll() { scrolled.value = window.scrollY > 8; }
onMounted(() => {
    document.addEventListener('keydown', onKeydown);
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
});
onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKeydown);
    window.removeEventListener('scroll', onScroll);
});

// Primary header navigation (user spec). Mega menus link into the real
// examination directory / catalogues.
const examSearch = (term) => `/examinations?search=${encodeURIComponent(term)}`;
const navItems = [
    { label: 'All Courses', href: '/courses' },
    { label: 'Loksewa', href: '/examinations/category/government-loksewa', mega: [
        { heading: 'Loksewa Aayog', links: [
            ['Section Officer', examSearch('Section Officer')],
            ['Nayab Subba', examSearch('Nayab Subba')],
            ['Kharidar', examSearch('Kharidar')],
            ['All Government & Loksewa', '/examinations/category/government-loksewa'],
        ]},
        { heading: 'Prepare', links: [
            ['Loksewa Courses', '/courses?category=government-loksewa'],
            ['Loksewa Mock Tests', '/mock-tests?category=government-loksewa'],
            ['Free Mock Tests', '/mock-tests?free=1'],
            ['Study Materials', '/resources'],
        ]},
        { heading: 'Also Popular', links: [
            ['Agriculture', examSearch('Agriculture')],
            ['Health Service', '/examinations/category/health'],
            ['Current Affairs', '/current-affairs'],
            ['Vacancy Notices', '/notices?type=vacancy'],
        ]},
    ]},
    { label: 'Government Exams', href: '/examinations', mega: [
        { heading: 'Government & Loksewa', links: [
            ['Loksewa Aayog', '/examinations/category/government-loksewa'],
            ['Agriculture', examSearch('Agriculture')],
            ['Engineering Posts', examSearch('Engineering')],
            ['All Examinations', '/examinations'],
        ]},
        { heading: 'Security Forces', links: [
            ['Nepal Police', examSearch('Nepal Police')],
            ['Nepal Army', examSearch('Nepal Army')],
            ['Armed Police Force', examSearch('Armed Police')],
            ['Security Courses', '/courses?category=security-forces'],
        ]},
        { heading: 'Health & Teaching', links: [
            ['Health Service', '/examinations/category/health'],
            ['Teacher Service Commission', examSearch('Teacher Service')],
            ['Teaching Exams', '/examinations/category/teaching'],
            ['Exam Notices', '/notices'],
        ]},
    ]},
    { label: 'Banking', href: '/examinations/category/banking-finance', mega: [
        { heading: 'Banking & Finance', links: [
            ['Banking Exams', '/examinations/category/banking-finance'],
            ['Nepal Rastra Bank (NRB)', examSearch('Nepal Rastra Bank')],
            ['Banking Courses', '/courses?category=banking-finance'],
            ['Banking Mock Tests', '/mock-tests?category=banking-finance'],
        ]},
        { heading: 'Practice', links: [
            ['Free Mock Tests', '/mock-tests?free=1'],
            ['Previous-Year Questions', '/mock-tests?type=previous_year'],
            ['Study Materials', '/resources'],
            ['Packages', '/packages'],
        ]},
    ]},
    { label: 'Teaching', href: '/examinations/category/teaching', mega: [
        { heading: 'Teaching', links: [
            ['Teacher Service Commission', examSearch('Teacher Service')],
            ['Teaching Examinations', '/examinations/category/teaching'],
            ['Teaching Courses', '/courses?category=teaching'],
            ['Teaching Mock Tests', '/mock-tests?category=teaching'],
        ]},
        { heading: 'For Teachers', links: [
            ['Become an Instructor', '/applications/teacher'],
            ['Study Materials', '/resources'],
            ['Blog & Guidance', '/blog'],
        ]},
    ]},
    { label: 'Entrance Exams', href: '/examinations/category/entrance-examinations', mega: [
        { heading: 'Entrance', links: [
            ['CEE (Medical)', examSearch('CEE')],
            ['IOE (Engineering)', examSearch('IOE')],
            ['CMAT (Management)', examSearch('CMAT')],
            ['All Entrance Exams', '/examinations/category/entrance-examinations'],
        ]},
        { heading: 'Prepare', links: [
            ['Entrance Courses', '/courses?category=entrance-examinations'],
            ['Entrance Mock Tests', '/mock-tests?category=entrance-examinations'],
            ['Free Mock Tests', '/mock-tests?free=1'],
        ]},
    ]},
    { label: 'Mock Tests', href: '/mock-tests', activePaths: ['/mock-tests', '/resources'], mega: [
        { heading: 'Practice Tests', links: [
            { label: 'All Mock Tests', href: '/mock-tests', icon: 'clipboard-check', desc: 'Full-length tests with instant results' },
            { label: 'Free Mock Tests', href: '/mock-tests?free=1', icon: 'play-circle', desc: 'Start practicing at no cost' },
            { label: 'Daily Free Quiz', href: '/mock-tests?type=daily', icon: 'calendar-check', desc: 'A short quiz every day' },
            { label: 'Previous-Year Questions', href: '/mock-tests?type=previous_year', icon: 'file-text', desc: 'Real past-paper practice' },
        ]},
        { heading: 'Study Resources', links: [
            { label: 'Study Materials', href: '/resources', icon: 'book-open', desc: 'Notes, PDFs and previous-year sets' },
            { label: 'Current Affairs', href: '/current-affairs', icon: 'newspaper', desc: 'Daily updates for every exam' },
            { label: 'Test Packages', href: '/packages', icon: 'package', desc: 'Bundled tests and materials' },
            { label: 'Blog & Guidance', href: '/blog', icon: 'file-text', desc: 'Preparation tips and strategies' },
        ]},
    ]},
];

// Footer keeps the admin-managed DB menu (Phase 10) with a spec fallback.
const fallbackFooter = [
    { label_en: 'About Us', url: '/page/about' }, { label_en: 'Contact', url: '/page/contact' },
    { label_en: 'All Courses', url: '/courses' }, { label_en: 'Exam Categories', url: '/examinations' },
    { label_en: 'Mock Tests', url: '/mock-tests' }, { label_en: 'Study Materials', url: '/resources' },
    { label_en: 'Become an Instructor', url: '/applications/teacher' },
    { label_en: 'Privacy Policy', url: '/page/privacy' }, { label_en: 'Terms and Conditions', url: '/page/terms' },
];
const footerDbItems = computed(() => (page.props.navigation?.footer || [])
    .filter(i => i.url && !['/login', '/register'].includes(i.url))
    .map(i => ({ label: i.label_en, href: i.url })));
const footerItems = computed(() => footerDbItems.value.length >= 4
    ? footerDbItems.value
    : fallbackFooter.map(i => ({ label: i.label_en, href: i.url })));

const footerColumns = [
    { heading: 'Learn', links: [
        ['All Courses', '/courses'], ['Mock Tests', '/mock-tests'], ['Free Mock Tests', '/mock-tests?free=1'],
        ['Study Materials', '/resources'], ['Packages', '/packages'], ['Current Affairs', '/current-affairs'],
    ]},
    { heading: 'Exam Categories', links: [
        ['Loksewa Aayog', '/examinations/category/government-loksewa'],
        ['Banking & NRB', '/examinations/category/banking-finance'],
        ['Security Forces', '/examinations/category/security-forces'],
        ['Teaching', '/examinations/category/teaching'],
        ['Health Service', '/examinations/category/health'],
        ['Entrance Exams', '/examinations/category/entrance-examinations'],
    ]},
    { heading: 'Company', links: [
        ['About Us', '/page/about'], ['Contact', '/page/contact'], ['Blog', '/blog'],
        ['Notices', '/notices'], ['Become an Instructor', '/applications/teacher'],
        ['Privacy Policy', '/page/privacy'], ['Terms and Conditions', '/page/terms'],
    ]},
];

const currentPath = computed(() => (page.url || '/').split('?')[0]);
function isActive(item) {
    const bases = item.activePaths ?? [item.href.split('?')[0]];
    return bases.some(base => currentPath.value === base || (base !== '/' && currentPath.value.startsWith(base + '/')));
}
// Mega links are [label, href] tuples, or objects with icon/description.
const linkLabel = (link) => Array.isArray(link) ? link[0] : link.label;
const linkHref = (link) => Array.isArray(link) ? link[1] : link.href;
</script>

<template>
    <div class="flex min-h-screen flex-col bg-white [overflow-x:clip]">
        <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-primary focus:px-4 focus:py-2 focus:text-white">Skip to content</a>

        <!-- Slim navy utility strip (not sticky; main bar below sticks) -->
        <div class="hidden bg-navy text-primary-light md:block">
            <div class="mx-auto flex min-h-[38px] w-full max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <p class="flex items-center gap-2 text-[13px] font-semibold tracking-wide">
                    <span class="h-1.5 w-1.5 rounded-full bg-accent" aria-hidden="true" />
                    Learn. Practice. Achieve.
                    <span class="hidden font-medium text-primary-light/70 lg:inline">· Nepal's examination preparation platform</span>
                </p>
                <nav class="flex items-center gap-1 text-[13px] font-semibold" aria-label="Quick links">
                    <Link href="/notices" class="link-underline inline-flex min-h-[38px] items-center px-2.5 transition-colors hover:text-white">Notices</Link>
                    <Link href="/current-affairs" class="link-underline inline-flex min-h-[38px] items-center px-2.5 transition-colors hover:text-white">Current Affairs</Link>
                    <Link href="/applications/teacher" class="ml-1 inline-flex min-h-[30px] items-center gap-1 rounded-full bg-accent px-3.5 font-bold text-navy transition hover:bg-amber-400">
                        Become an Instructor
                        <svg class="arrow-move h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                    </Link>
                </nav>
            </div>
        </div>

        <header class="sticky top-0 z-40 border-b bg-white/90 backdrop-blur-xl transition-shadow duration-300"
            :class="scrolled ? 'border-transparent shadow-[0_12px_32px_-12px_rgba(11,37,69,0.28)]' : 'border-line/80 shadow-none'"
            @mouseleave="openMega = null">
            <div class="mx-auto flex min-h-[72px] w-full max-w-[1480px] items-center gap-2 px-3 sm:gap-2.5 sm:px-5">
                <AppLogo href="/" hide-text-on-mobile class="shrink-0" />

                <nav class="ml-1 hidden flex-1 items-center justify-center gap-0 min-[1280px]:flex 2xl:gap-0.5" aria-label="Main navigation">
                    <div v-for="item in navItems" :key="item.label" class="relative"
                        @mouseenter="openMega = item.mega ? item.label : null">
                        <Link :href="item.href"
                            class="nav-pill flex min-h-[44px] items-center gap-1 whitespace-nowrap rounded-full px-2 text-[13px] font-semibold min-[1280px]:px-2.5 min-[1280px]:text-[13.5px] 2xl:px-3.5 2xl:text-[14.5px]"
                            :class="[
                                isActive(item) || openMega === item.label ? 'text-primary' : 'text-heading hover:text-primary',
                                openMega === item.label ? 'is-open bg-primary-light/60' : 'hover:bg-surface',
                                isActive(item) ? 'is-active' : '',
                            ]"
                            :aria-current="isActive(item) ? 'page' : undefined"
                            :aria-expanded="item.mega ? openMega === item.label : undefined"
                            :aria-haspopup="item.mega ? 'true' : undefined"
                            @focus="openMega = item.mega ? item.label : null"
                            @click="openMega = null">
                            <span v-if="isActive(item)" class="h-1.5 w-1.5 shrink-0 rounded-full bg-accent" aria-hidden="true" />
                            {{ item.label }}
                            <svg v-if="item.mega" class="h-3.5 w-3.5 transition-transform duration-300" :class="openMega === item.label ? 'rotate-180' : ''"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                                <path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </Link>
                    </div>
                </nav>

                <div class="ml-auto flex items-center gap-1.5 sm:gap-2 min-[1280px]:ml-0">
                    <!-- Expanding search pill (wide screens) -->
                    <form class="search-pill hidden items-center gap-2 rounded-full border border-line bg-surface py-1 pl-3.5 pr-1.5 2xl:flex"
                        role="search" @submit.prevent="submitSearch">
                        <label class="sr-only" for="header-search">Search examinations, courses and tests</label>
                        <svg class="h-[18px] w-[18px] shrink-0 text-body" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true">
                            <circle cx="11" cy="11" r="7" /><path d="m20 20-3.8-3.8" stroke-linecap="round" />
                        </svg>
                        <input id="header-search" v-model="searchQuery" type="search" placeholder="Search exams, courses…"
                            class="search-pill min-h-[36px] w-36 bg-transparent text-sm font-medium text-heading outline-none placeholder:text-body focus:w-60" />
                        <button type="submit" class="min-h-[36px] shrink-0 rounded-full bg-primary px-3.5 text-[13px] font-bold text-white transition hover:bg-primary-dark">Search</button>
                    </form>
                    <!-- Search toggle (below 2xl; hidden on phones, drawer has search) -->
                    <button type="button" class="hidden min-h-[44px] min-w-[44px] items-center justify-center rounded-full text-heading transition hover:bg-surface hover:text-primary sm:flex 2xl:hidden"
                        :aria-expanded="searchOpen" aria-label="Search" @click="toggleSearch">
                        <svg class="h-[22px] w-[22px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true">
                            <circle cx="11" cy="11" r="7" /><path d="m20 20-3.8-3.8" stroke-linecap="round" />
                        </svg>
                    </button>

                    <template v-if="authUser">
                        <Link :href="dashboardHref"
                            class="btn-lift hidden min-h-[44px] items-center gap-1.5 rounded-full bg-gradient-to-r from-primary to-navy px-5 text-sm font-bold text-white shadow-md shadow-primary/25 lg:inline-flex">
                            Dashboard
                            <svg class="arrow-move h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        </Link>
                        <div class="relative">
                            <button type="button" class="flex min-h-[44px] items-center gap-2 rounded-full py-1 pl-1 pr-2 transition hover:bg-surface"
                                :aria-expanded="userMenuOpen" aria-haspopup="true" aria-label="Account menu" @click="userMenuOpen = !userMenuOpen">
                                <span class="flex h-9 w-9 items-center justify-center rounded-full bg-gradient-to-br from-primary to-navy text-[13px] font-bold text-white ring-2 ring-primary-light">{{ initials }}</span>
                                <span class="hidden max-w-[110px] truncate text-sm font-semibold text-heading lg:block">{{ authUser.name }}</span>
                                <svg class="hidden h-3.5 w-3.5 text-body transition-transform duration-300 lg:block" :class="userMenuOpen ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                            </button>
                            <div v-if="userMenuOpen" class="menu-in absolute right-0 top-[calc(100%+10px)] w-56 overflow-hidden rounded-2xl border border-line bg-white p-2 shadow-[0_24px_48px_-16px_rgba(11,37,69,0.35)]" role="menu">
                                <p class="truncate px-3 pb-1 pt-2 text-sm font-bold text-heading">{{ authUser.name }}</p>
                                <Link :href="dashboardHref" class="group flex min-h-[44px] items-center justify-between rounded-xl px-3 text-sm font-semibold text-heading transition hover:bg-surface hover:text-primary" role="menuitem" @click="userMenuOpen = false">Dashboard
                                    <svg class="arrow-reveal h-3.5 w-3.5 text-accent-dark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                </Link>
                                <Link href="/profile" class="group flex min-h-[44px] items-center justify-between rounded-xl px-3 text-sm font-semibold text-heading transition hover:bg-surface hover:text-primary" role="menuitem" @click="userMenuOpen = false">My Profile
                                    <svg class="arrow-reveal h-3.5 w-3.5 text-accent-dark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                </Link>
                                <button type="button" class="flex min-h-[44px] w-full items-center rounded-xl px-3 text-left text-sm font-semibold text-heading transition hover:bg-surface hover:text-primary" role="menuitem" @click="logout">Log out</button>
                            </div>
                        </div>
                    </template>
                    <template v-else>
                        <Link :href="route('login')"
                            class="btn-lift inline-flex min-h-[44px] items-center whitespace-nowrap rounded-full border-[1.5px] border-navy/70 px-3.5 text-[13.5px] font-bold text-navy transition hover:border-navy hover:bg-navy hover:text-white sm:px-4 sm:text-sm 2xl:px-5 2xl:text-[15px]">
                            Login
                        </Link>
                        <Link :href="route('register')"
                            class="btn-lift inline-flex min-h-[44px] items-center gap-1.5 whitespace-nowrap rounded-full bg-gradient-to-r from-primary to-navy px-3.5 text-[13.5px] font-bold text-white shadow-lg shadow-primary/30 sm:px-4 sm:text-sm 2xl:px-5 2xl:text-[15px]">
                            Sign Up
                            <svg class="arrow-move hidden h-3.5 w-3.5 sm:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        </Link>
                    </template>
                    <button type="button"
                        class="flex min-h-[44px] min-w-[44px] items-center justify-center rounded-full text-heading transition hover:bg-surface hover:text-primary min-[1280px]:hidden"
                        :aria-expanded="mobileOpen" aria-label="Toggle menu" @click="mobileOpen = !mobileOpen">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path v-if="!mobileOpen" d="M4 7h16M4 12h16M4 17h16" stroke-linecap="round" />
                            <path v-else d="M6 6l12 12M18 6L6 18" stroke-linecap="round" />
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Expanding search row -->
            <div v-if="searchOpen" class="search-in border-t border-line/80 bg-surface/80">
                <form class="mx-auto flex w-full max-w-3xl items-center gap-2 px-4 py-2.5 sm:px-6 sm:py-3.5" role="search" @submit.prevent="submitSearch">
                    <label class="sr-only" for="site-search">Search examinations, courses and tests</label>
                    <div class="search-pill flex min-h-[44px] min-w-0 flex-1 items-center gap-1.5 rounded-full border border-line bg-white pl-3 pr-1 sm:min-h-[50px] sm:gap-2 sm:pl-4 sm:pr-1.5">
                        <svg class="h-5 w-5 shrink-0 text-body" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true">
                            <circle cx="11" cy="11" r="7" /><path d="m20 20-3.8-3.8" stroke-linecap="round" />
                        </svg>
                        <input id="site-search" ref="searchInput" v-model="searchQuery" type="search"
                            placeholder="कुन परीक्षाको तयारी गर्दै हुनुहुन्छ?"
                            class="min-h-[40px] min-w-0 flex-1 truncate bg-transparent text-base text-heading outline-none placeholder:text-[13px] placeholder:text-body sm:min-h-[44px] sm:text-[15px] sm:placeholder:text-[15px]" />
                        <button type="submit" class="btn-lift min-h-[38px] shrink-0 rounded-full bg-primary px-3.5 text-[13px] font-bold text-white hover:bg-primary-dark sm:min-h-[42px] sm:px-5 sm:text-sm">Search</button>
                    </div>
                </form>
            </div>

            <!-- Mega menu panel: link columns + featured Free Mock Test card -->
            <div v-for="item in navItems.filter(i => i.mega)" :key="'mega-' + item.label">
                <div v-if="openMega === item.label" class="absolute inset-x-0 top-full hidden min-[1280px]:block"
                    @mouseenter="openMega = item.label">
                    <div class="menu-in mx-auto w-full max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div class="grid gap-2 overflow-hidden rounded-b-[28px] border border-t-0 border-line bg-white p-6 shadow-[0_32px_56px_-20px_rgba(11,37,69,0.35)]"
                            :class="item.mega.length === 3 ? 'grid-cols-[1fr_1fr_1fr_300px]' : 'grid-cols-[1fr_1fr_320px]'">
                            <div v-for="col in item.mega" :key="col.heading" class="px-2">
                                <h3 class="mb-2.5 flex items-center gap-2 px-2 text-[12px] font-extrabold uppercase tracking-[0.14em] text-accent-dark">
                                    <span class="h-4 w-1 rounded-full bg-accent" aria-hidden="true" />{{ col.heading }}
                                </h3>
                                <ul class="space-y-0.5">
                                    <li v-for="link in col.links" :key="linkLabel(link)">
                                        <Link :href="linkHref(link)" class="group flex min-h-[44px] items-center gap-3 rounded-xl px-3 py-1.5 text-[15px] font-medium text-heading transition hover:bg-surface hover:text-primary"
                                            @click="openMega = null">
                                            <span v-if="!Array.isArray(link) && link.icon" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-primary-light/50 text-primary-dark transition group-hover:bg-accent group-hover:text-navy">
                                                <AppIcon :name="link.icon" class="h-[18px] w-[18px]" />
                                            </span>
                                            <span class="min-w-0 flex-1">
                                                <span class="block leading-snug">{{ linkLabel(link) }}</span>
                                                <span v-if="!Array.isArray(link) && link.desc" class="block text-[12.5px] font-normal leading-snug text-body">{{ link.desc }}</span>
                                            </span>
                                            <svg class="arrow-reveal h-4 w-4 shrink-0 text-accent-dark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                        </Link>
                                    </li>
                                </ul>
                            </div>
                            <!-- Featured panel -->
                            <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-navy via-navy-soft to-primary p-6 text-white">
                                <span class="pointer-events-none absolute -right-10 -top-12 h-36 w-36 rounded-full bg-accent/30 blur-2xl" aria-hidden="true" />
                                <span class="pointer-events-none absolute -bottom-14 -left-8 h-32 w-32 rounded-full bg-primary/60 blur-2xl" aria-hidden="true" />
                                <div class="relative">
                                    <p class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-1 text-[11px] font-extrabold uppercase tracking-[0.12em] text-accent">
                                        <span class="live-dot h-1.5 w-1.5 rounded-full bg-red-500" aria-hidden="true" /> Free Mock Test
                                    </p>
                                    <p class="mt-3.5 text-[19px] font-extrabold leading-snug tracking-tight">Practice like the real exam — free.</p>
                                    <p class="mt-1.5 text-sm leading-relaxed text-primary-light">Timed tests with instant results and weak-topic analysis.</p>
                                    <Link href="/mock-tests?free=1" class="btn-lift mt-4 inline-flex min-h-[44px] items-center gap-1.5 rounded-full bg-accent px-5 text-sm font-bold text-navy shadow-lg hover:bg-amber-400"
                                        @click="openMega = null">
                                        Start Free Test
                                        <svg class="arrow-move h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                    </Link>
                                </div>
                                <div class="accent-line absolute inset-x-0 bottom-0" aria-hidden="true" />
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Mobile drawer -->
            <nav v-if="mobileOpen" class="drawer-in max-h-[calc(100dvh-72px)] overflow-y-auto border-t border-line/80 bg-white px-4 pb-5 pt-3 shadow-[0_24px_40px_-20px_rgba(11,37,69,0.35)] min-[1280px]:hidden" aria-label="Mobile navigation">
                <form class="search-pill mb-3 flex items-center gap-1.5 rounded-full border border-line bg-surface py-1 pl-3 pr-1" role="search" @submit.prevent="submitSearch">
                    <label class="sr-only" for="mobile-search">Search</label>
                    <svg class="h-5 w-5 shrink-0 text-body" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true">
                        <circle cx="11" cy="11" r="7" /><path d="m20 20-3.8-3.8" stroke-linecap="round" />
                    </svg>
                    <input id="mobile-search" v-model="searchQuery" type="search" placeholder="कुन परीक्षाको तयारी गर्दै हुनुहुन्छ?"
                        class="min-h-[40px] min-w-0 flex-1 truncate bg-transparent text-base text-heading outline-none placeholder:text-[13px] placeholder:text-body" />
                    <button type="submit" class="min-h-[38px] shrink-0 rounded-full bg-primary px-3.5 text-[13px] font-bold text-white">Search</button>
                </form>
                <div v-for="item in navItems" :key="'m-' + item.label">
                    <div class="flex items-center">
                        <Link :href="item.href" class="flex min-h-[50px] flex-1 items-center gap-2 rounded-xl px-3 text-[15.5px] font-semibold transition"
                            :class="isActive(item) ? 'bg-primary-light/60 text-primary-dark' : 'text-heading hover:bg-surface'"
                            :aria-current="isActive(item) ? 'page' : undefined"
                            @click="mobileOpen = false">
                            <span v-if="isActive(item)" class="h-1.5 w-1.5 rounded-full bg-accent" aria-hidden="true" />{{ item.label }}
                        </Link>
                        <button v-if="item.mega" type="button" class="flex min-h-[50px] min-w-[48px] items-center justify-center rounded-xl text-heading transition hover:bg-surface"
                            :aria-expanded="mobileSection === item.label" :aria-label="`Expand ${item.label}`"
                            @click="mobileSection = mobileSection === item.label ? null : item.label">
                            <svg class="h-5 w-5 transition-transform duration-300" :class="mobileSection === item.label ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        </button>
                    </div>
                    <div v-if="item.mega && mobileSection === item.label" class="accordion-in mb-2 ml-3 border-l-2 border-accent/60 pl-3">
                        <div v-for="col in item.mega" :key="col.heading" class="py-1.5">
                            <p class="px-2 text-[11.5px] font-extrabold uppercase tracking-[0.13em] text-accent-dark">{{ col.heading }}</p>
                            <Link v-for="link in col.links" :key="linkLabel(link)" :href="linkHref(link)"
                                class="group flex min-h-[44px] items-center gap-2.5 rounded-lg px-2 text-[15px] font-medium text-heading transition hover:bg-surface hover:text-primary"
                                @click="mobileOpen = false">
                                <AppIcon v-if="!Array.isArray(link) && link.icon" :name="link.icon" class="h-[18px] w-[18px] shrink-0 text-primary" />
                                <span class="min-w-0 flex-1">{{ linkLabel(link) }}</span>
                                <svg class="arrow-reveal h-3.5 w-3.5 text-accent-dark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                            </Link>
                        </div>
                    </div>
                </div>
                <div class="mt-3 flex flex-wrap gap-2">
                    <Link href="/notices" class="inline-flex min-h-[44px] items-center rounded-full bg-surface px-4 text-sm font-semibold text-heading transition hover:text-primary" @click="mobileOpen = false">Notices</Link>
                    <Link href="/current-affairs" class="inline-flex min-h-[44px] items-center rounded-full bg-surface px-4 text-sm font-semibold text-heading transition hover:text-primary" @click="mobileOpen = false">Current Affairs</Link>
                    <Link href="/applications/teacher" class="inline-flex min-h-[44px] items-center rounded-full bg-amber-100 px-4 text-sm font-bold text-accent-dark transition hover:bg-amber-200" @click="mobileOpen = false">Become an Instructor</Link>
                </div>
                <div class="mt-4 border-t border-line pt-4">
                    <template v-if="authUser">
                        <Link :href="dashboardHref" class="btn-lift flex min-h-[52px] items-center justify-center gap-1.5 rounded-full bg-gradient-to-r from-primary to-navy text-[15px] font-bold text-white shadow-lg shadow-primary/25" @click="mobileOpen = false">
                            Dashboard
                            <svg class="arrow-move h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        </Link>
                        <button type="button" class="mt-2 flex min-h-[48px] w-full items-center justify-center rounded-full text-[15px] font-semibold text-heading transition hover:bg-surface" @click="logout">Log out</button>
                    </template>
                    <div v-else class="grid grid-cols-2 gap-3">
                        <Link :href="route('login')" class="btn-lift flex min-h-[52px] items-center justify-center rounded-full border-[1.5px] border-navy/70 text-[15px] font-bold text-navy transition hover:bg-navy hover:text-white" @click="mobileOpen = false">Login</Link>
                        <Link :href="route('register')" class="btn-lift flex min-h-[52px] items-center justify-center gap-1.5 rounded-full bg-gradient-to-r from-primary to-navy text-[15px] font-bold text-white shadow-lg shadow-primary/30" @click="mobileOpen = false">
                            Sign Up
                            <svg class="arrow-move h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        </Link>
                    </div>
                </div>
            </nav>
        </header>

        <main id="main-content" class="flex-1">
            <div v-if="flashSuccess || flashError" class="mx-auto w-full max-w-7xl px-4 pt-4 sm:px-6 lg:px-8">
                <AppAlert v-if="flashSuccess" variant="success" dismissible>{{ flashSuccess }}</AppAlert>
                <AppAlert v-if="flashError" variant="error" dismissible>{{ flashError }}</AppAlert>
            </div>
            <slot />
        </main>

        <footer class="bg-navy text-primary-light">
            <div class="accent-line" aria-hidden="true" />
            <div class="mx-auto grid w-full max-w-7xl gap-10 px-4 py-12 sm:px-6 md:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr_1fr] lg:px-8">
                <div>
                    <AppLogo href="/" light img-class="h-16 sm:h-[72px]" />
                    <p class="mt-4 max-w-sm text-sm leading-relaxed text-primary-light/90">
                        Nepal's online learning platform for Loksewa, banking, teaching, security,
                        health and entrance examinations — in Nepali and English.
                    </p>
                    <p class="mt-3 text-sm font-semibold text-white">Learn. Practice. Achieve.</p>
                    <div class="mt-5 flex gap-2.5">
                        <Link v-for="s in ['Facebook', 'YouTube', 'Instagram', 'TikTok']" :key="s" href="/page/contact"
                            :aria-label="`ParikshyaMantra on ${s} (contact page)`"
                            class="btn-lift flex h-11 w-11 items-center justify-center rounded-xl bg-white/10 text-white hover:bg-accent hover:text-navy">
                            <svg v-if="s === 'Facebook'" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M14 8h2.5V4.5H14A4.5 4.5 0 0 0 9.5 9v2H7v3.5h2.5V21H13v-6.5h2.6l.9-3.5H13V9c0-.6.4-1 1-1Z" /></svg>
                            <svg v-else-if="s === 'YouTube'" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M22 12s0-3.3-.4-4.8a2.5 2.5 0 0 0-1.8-1.8C18.3 5 12 5 12 5s-6.3 0-7.8.4A2.5 2.5 0 0 0 2.4 7.2C2 8.7 2 12 2 12s0 3.3.4 4.8c.2.9.9 1.6 1.8 1.8C5.7 19 12 19 12 19s6.3 0 7.8-.4a2.5 2.5 0 0 0 1.8-1.8c.4-1.5.4-4.8.4-4.8ZM10 15.5v-7l6 3.5Z" /></svg>
                            <svg v-else-if="s === 'Instagram'" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3.5" y="3.5" width="17" height="17" rx="5" /><circle cx="12" cy="12" r="4" /><circle cx="17.2" cy="6.8" r="1.1" fill="currentColor" stroke="none" /></svg>
                            <svg v-else class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16.5 3c.4 2.2 1.8 3.7 4 4v3c-1.6 0-3-.5-4-1.3v6.6a5.9 5.9 0 1 1-5.9-5.9c.3 0 .7 0 1 .1v3.1a2.9 2.9 0 1 0 2 2.7V3Z" /></svg>
                        </Link>
                    </div>
                    <a v-if="androidApkUrl" :href="androidApkUrl" download
                        class="btn-lift mt-5 inline-flex min-h-[48px] items-center gap-2.5 rounded-xl bg-white/10 px-4 text-sm font-bold text-white hover:bg-accent hover:text-navy">
                        <AppIcon name="android" class="h-5 w-5 shrink-0" />
                        Download Android App (APK)
                    </a>
                </div>
                <nav v-for="col in footerColumns" :key="col.heading" :aria-label="col.heading">
                    <h3 class="mb-3 text-[13px] font-bold uppercase tracking-[0.14em] text-accent">{{ col.heading }}</h3>
                    <ul>
                        <li v-for="[label, href] in col.links" :key="label">
                            <Link :href="href" class="group inline-flex min-h-[40px] items-center gap-1 text-sm font-medium text-primary-light transition-all duration-300 hover:translate-x-1 hover:text-white">{{ label }}</Link>
                        </li>
                    </ul>
                </nav>
            </div>
            <div v-if="footerItems.length" class="border-t border-white/10">
                <nav class="mx-auto flex w-full max-w-7xl flex-wrap gap-x-6 gap-y-1 px-4 py-3 sm:px-6 lg:px-8" aria-label="Footer quick links">
                    <Link v-for="item in footerItems" :key="item.href + item.label" :href="item.href"
                        class="link-underline inline-flex min-h-[36px] items-center text-[13px] font-medium text-primary-light/80 transition-colors hover:text-white">{{ item.label }}</Link>
                </nav>
            </div>
            <div class="border-t border-white/10 py-5 text-center text-[13px] text-primary-light/80">
                © {{ new Date().getFullYear() }} ParikshyaMantra · Learn. Practice. Achieve. · परीक्षा मन्त्र
            </div>
        </footer>
    </div>
</template>
