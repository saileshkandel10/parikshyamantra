<script setup>
import { computed, inject, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppLogo from '@/Components/AppLogo.vue';
import AppAlert from '@/Components/AppAlert.vue';

const page = usePage();
const route = inject('route');
const mobileOpen = ref(false);
const openMega = ref(null);
const searchOpen = ref(false);
const searchQuery = ref('');
const searchInput = ref(null);
const userMenuOpen = ref(false);
const mobileSection = ref(null);

const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);
const authUser = computed(() => page.props.auth?.user);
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
    if (e.key === 'Escape') { openMega.value = null; searchOpen.value = false; userMenuOpen.value = false; }
}
onMounted(() => document.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => document.removeEventListener('keydown', onKeydown));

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
    { label: 'Mock Tests', href: '/mock-tests' },
    { label: 'Study Materials', href: '/resources' },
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

function isActive(item) {
    return typeof window !== 'undefined' && (window.location.pathname === item.href
        || (item.href !== '/' && window.location.pathname.startsWith(item.href.split('?')[0])));
}
</script>

<template>
    <div class="flex min-h-screen flex-col bg-white">
        <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-primary focus:px-4 focus:py-2 focus:text-white">Skip to content</a>
        <header class="sticky top-0 z-40 border-b border-line bg-white/95 shadow-[0_1px_12px_rgba(11,37,69,0.06)] backdrop-blur"
            @mouseleave="openMega = null">
            <div class="mx-auto flex min-h-[68px] w-full max-w-7xl items-center gap-3 px-4 sm:px-6 lg:px-8">
                <AppLogo href="/" class="shrink-0" />

                <nav class="ml-2 hidden flex-1 items-center justify-center gap-0.5 xl:flex" aria-label="Main navigation">
                    <div v-for="item in navItems" :key="item.label" class="relative"
                        @mouseenter="openMega = item.mega ? item.label : null">
                        <Link :href="item.href"
                            class="flex min-h-[44px] items-center gap-1 whitespace-nowrap rounded-xl px-3 text-[14.5px] font-semibold transition"
                            :class="isActive(item) || openMega === item.label ? 'text-primary' : 'text-heading hover:text-primary'"
                            :aria-current="isActive(item) ? 'page' : undefined"
                            :aria-expanded="item.mega ? openMega === item.label : undefined"
                            :aria-haspopup="item.mega ? 'true' : undefined"
                            @focus="openMega = item.mega ? item.label : null"
                            @click="openMega = null">
                            {{ item.label }}
                            <svg v-if="item.mega" class="h-3.5 w-3.5 transition-transform" :class="openMega === item.label ? 'rotate-180' : ''"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                                <path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </Link>
                    </div>
                </nav>

                <div class="ml-auto flex items-center gap-1.5 xl:ml-0">
                    <button type="button" class="flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl text-heading transition hover:bg-surface hover:text-primary"
                        :aria-expanded="searchOpen" aria-label="Search" @click="toggleSearch">
                        <svg class="h-5.5 w-5.5 h-[22px] w-[22px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true">
                            <circle cx="11" cy="11" r="7" /><path d="m20 20-3.8-3.8" stroke-linecap="round" />
                        </svg>
                    </button>
                    <template v-if="authUser">
                        <div class="relative hidden sm:block">
                            <button type="button" class="flex min-h-[44px] items-center gap-2 rounded-xl px-2 transition hover:bg-surface"
                                :aria-expanded="userMenuOpen" aria-haspopup="true" @click="userMenuOpen = !userMenuOpen">
                                <span class="flex h-9 w-9 items-center justify-center rounded-full bg-primary text-[13px] font-bold text-white">{{ initials }}</span>
                                <span class="hidden max-w-[110px] truncate text-sm font-semibold text-heading lg:block">{{ authUser.name }}</span>
                            </button>
                            <div v-if="userMenuOpen" class="absolute right-0 top-[calc(100%+8px)] w-52 rounded-2xl border border-line bg-white p-2 shadow-xl" role="menu">
                                <Link :href="dashboardHref" class="flex min-h-[44px] items-center rounded-xl px-3 text-sm font-semibold text-heading hover:bg-surface" role="menuitem" @click="userMenuOpen = false">Dashboard</Link>
                                <Link href="/profile" class="flex min-h-[44px] items-center rounded-xl px-3 text-sm font-semibold text-heading hover:bg-surface" role="menuitem" @click="userMenuOpen = false">My Profile</Link>
                                <button type="button" class="flex min-h-[44px] w-full items-center rounded-xl px-3 text-left text-sm font-semibold text-heading hover:bg-surface" role="menuitem" @click="logout">Log out</button>
                            </div>
                        </div>
                    </template>
                    <template v-else>
                        <Link :href="route('login')" class="hidden min-h-[44px] items-center rounded-xl px-4 text-[15px] font-semibold text-heading transition hover:text-primary sm:inline-flex">
                            Login
                        </Link>
                        <Link :href="route('register')" class="inline-flex min-h-[44px] items-center rounded-xl bg-accent px-5 text-[15px] font-bold text-navy transition hover:bg-amber-400">
                            Register
                        </Link>
                    </template>
                    <button type="button"
                        class="flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl text-heading hover:bg-surface xl:hidden"
                        :aria-expanded="mobileOpen" aria-label="Toggle menu" @click="mobileOpen = !mobileOpen">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path v-if="!mobileOpen" d="M4 7h16M4 12h16M4 17h16" stroke-linecap="round" />
                            <path v-else d="M6 6l12 12M18 6L6 18" stroke-linecap="round" />
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Expanding search -->
            <div v-if="searchOpen" class="border-t border-line bg-surface">
                <form class="mx-auto flex w-full max-w-3xl items-center gap-2 px-4 py-3 sm:px-6" role="search" @submit.prevent="submitSearch">
                    <label class="sr-only" for="site-search">Search examinations, courses and tests</label>
                    <input id="site-search" ref="searchInput" v-model="searchQuery" type="search"
                        placeholder="कुन परीक्षाको तयारी गर्दै हुनुहुन्छ?"
                        class="min-h-[48px] flex-1 rounded-xl border border-line bg-white px-4 text-[15px] text-heading outline-none focus:border-primary" />
                    <button type="submit" class="min-h-[48px] rounded-xl bg-primary px-5 text-sm font-bold text-white transition hover:bg-primary-dark">Search</button>
                </form>
            </div>

            <!-- Mega menu panel -->
            <div v-for="item in navItems.filter(i => i.mega)" :key="'mega-' + item.label">
                <div v-if="openMega === item.label" class="absolute inset-x-0 top-full hidden border-b border-line bg-white shadow-xl xl:block"
                    @mouseenter="openMega = item.label">
                    <div class="mx-auto grid w-full max-w-7xl gap-8 px-4 py-7 sm:px-6 lg:px-8"
                        :class="item.mega.length === 3 ? 'grid-cols-3' : 'grid-cols-2'">
                        <div v-for="col in item.mega" :key="col.heading">
                            <h3 class="mb-3 text-[13px] font-bold uppercase tracking-[0.12em] text-accent-dark">{{ col.heading }}</h3>
                            <ul class="space-y-0.5">
                                <li v-for="[label, href] in col.links" :key="label">
                                    <Link :href="href" class="flex min-h-[40px] items-center rounded-lg px-2 text-[15px] font-medium text-heading transition hover:bg-surface hover:text-primary"
                                        @click="openMega = null">{{ label }}</Link>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Mobile drawer -->
            <nav v-if="mobileOpen" class="max-h-[calc(100vh-68px)] overflow-y-auto border-t border-line bg-white px-4 py-3 xl:hidden" aria-label="Mobile navigation">
                <form class="mb-2 flex items-center gap-2" role="search" @submit.prevent="submitSearch">
                    <label class="sr-only" for="mobile-search">Search</label>
                    <input id="mobile-search" v-model="searchQuery" type="search" placeholder="कुन परीक्षाको तयारी गर्दै हुनुहुन्छ?"
                        class="min-h-[48px] flex-1 rounded-xl border border-line bg-surface px-4 text-[15px] text-heading outline-none focus:border-primary" />
                    <button type="submit" class="min-h-[48px] rounded-xl bg-primary px-4 text-sm font-bold text-white">Search</button>
                </form>
                <div v-for="item in navItems" :key="'m-' + item.label">
                    <div class="flex items-center">
                        <Link :href="item.href" class="flex min-h-[48px] flex-1 items-center rounded-xl px-3 text-[15px] font-semibold"
                            :class="isActive(item) ? 'bg-primary-light/50 text-primary-dark' : 'text-heading'"
                            @click="mobileOpen = false">{{ item.label }}</Link>
                        <button v-if="item.mega" type="button" class="flex min-h-[48px] min-w-[48px] items-center justify-center rounded-xl text-heading"
                            :aria-expanded="mobileSection === item.label" :aria-label="`Expand ${item.label}`"
                            @click="mobileSection = mobileSection === item.label ? null : item.label">
                            <svg class="h-5 w-5 transition-transform" :class="mobileSection === item.label ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        </button>
                    </div>
                    <div v-if="item.mega && mobileSection === item.label" class="mb-2 ml-3 border-l-2 border-primary-light pl-3">
                        <div v-for="col in item.mega" :key="col.heading" class="py-1.5">
                            <p class="px-2 text-[12px] font-bold uppercase tracking-wider text-accent-dark">{{ col.heading }}</p>
                            <Link v-for="[label, href] in col.links" :key="label" :href="href"
                                class="flex min-h-[44px] items-center rounded-lg px-2 text-[15px] font-medium text-heading hover:text-primary"
                                @click="mobileOpen = false">{{ label }}</Link>
                        </div>
                    </div>
                </div>
                <div class="mt-2 border-t border-line pt-2">
                    <template v-if="authUser">
                        <Link :href="dashboardHref" class="flex min-h-[48px] items-center rounded-xl px-3 text-[15px] font-bold text-primary" @click="mobileOpen = false">Dashboard</Link>
                        <button type="button" class="flex min-h-[48px] w-full items-center rounded-xl px-3 text-left text-[15px] font-semibold text-heading" @click="logout">Log out</button>
                    </template>
                    <template v-else>
                        <Link :href="route('login')" class="flex min-h-[48px] items-center rounded-xl px-3 text-[15px] font-semibold text-heading" @click="mobileOpen = false">Login</Link>
                        <Link :href="route('register')" class="flex min-h-[48px] items-center rounded-xl px-3 text-[15px] font-bold text-primary" @click="mobileOpen = false">Register</Link>
                    </template>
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
            <div class="mx-auto grid w-full max-w-7xl gap-10 px-4 py-12 sm:px-6 md:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr_1fr] lg:px-8">
                <div>
                    <AppLogo href="/" light />
                    <p class="mt-4 max-w-sm text-sm leading-relaxed text-primary-light/90">
                        Nepal's online learning platform for Loksewa, banking, teaching, security,
                        health and entrance examinations — in Nepali and English.
                    </p>
                    <p class="mt-3 text-sm font-semibold text-white">Learn. Practice. Achieve.</p>
                    <div class="mt-5 flex gap-2.5">
                        <Link v-for="s in ['Facebook', 'YouTube', 'Instagram', 'TikTok']" :key="s" href="/page/contact"
                            :aria-label="`ParikshyaMantra on ${s} (contact page)`"
                            class="flex h-11 w-11 items-center justify-center rounded-xl bg-white/10 text-white transition hover:bg-accent hover:text-navy">
                            <svg v-if="s === 'Facebook'" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M14 8h2.5V4.5H14A4.5 4.5 0 0 0 9.5 9v2H7v3.5h2.5V21H13v-6.5h2.6l.9-3.5H13V9c0-.6.4-1 1-1Z" /></svg>
                            <svg v-else-if="s === 'YouTube'" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M22 12s0-3.3-.4-4.8a2.5 2.5 0 0 0-1.8-1.8C18.3 5 12 5 12 5s-6.3 0-7.8.4A2.5 2.5 0 0 0 2.4 7.2C2 8.7 2 12 2 12s0 3.3.4 4.8c.2.9.9 1.6 1.8 1.8C5.7 19 12 19 12 19s6.3 0 7.8-.4a2.5 2.5 0 0 0 1.8-1.8c.4-1.5.4-4.8.4-4.8ZM10 15.5v-7l6 3.5Z" /></svg>
                            <svg v-else-if="s === 'Instagram'" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3.5" y="3.5" width="17" height="17" rx="5" /><circle cx="12" cy="12" r="4" /><circle cx="17.2" cy="6.8" r="1.1" fill="currentColor" stroke="none" /></svg>
                            <svg v-else class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16.5 3c.4 2.2 1.8 3.7 4 4v3c-1.6 0-3-.5-4-1.3v6.6a5.9 5.9 0 1 1-5.9-5.9c.3 0 .7 0 1 .1v3.1a2.9 2.9 0 1 0 2 2.7V3Z" /></svg>
                        </Link>
                    </div>
                </div>
                <nav v-for="col in footerColumns" :key="col.heading" :aria-label="col.heading">
                    <h3 class="mb-3 text-[13px] font-bold uppercase tracking-[0.14em] text-accent">{{ col.heading }}</h3>
                    <ul>
                        <li v-for="[label, href] in col.links" :key="label">
                            <Link :href="href" class="inline-flex min-h-[40px] items-center text-sm font-medium text-primary-light transition hover:text-white">{{ label }}</Link>
                        </li>
                    </ul>
                </nav>
            </div>
            <div v-if="footerItems.length" class="border-t border-white/10">
                <nav class="mx-auto flex w-full max-w-7xl flex-wrap gap-x-6 gap-y-1 px-4 py-3 sm:px-6 lg:px-8" aria-label="Footer quick links">
                    <Link v-for="item in footerItems" :key="item.href + item.label" :href="item.href"
                        class="inline-flex min-h-[36px] items-center text-[13px] font-medium text-primary-light/80 transition hover:text-white">{{ item.label }}</Link>
                </nav>
            </div>
            <div class="border-t border-white/10 py-5 text-center text-[13px] text-primary-light/80">
                © {{ new Date().getFullYear() }} ParikshyaMantra · Learn. Practice. Achieve. · परीक्षा मन्त्र
            </div>
        </footer>
    </div>
</template>
