<script setup>
import { computed, inject, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppLogo from '@/Components/AppLogo.vue';
import AppAlert from '@/Components/AppAlert.vue';

const page = usePage();
const route = inject('route');
const mobileOpen = ref(false);

const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);

const authUser = computed(() => page.props.auth?.user);
const dashboardHref = computed(() => authUser.value?.portals?.[0]?.href ?? '/profile');

function logout() {
    router.post(route('logout'));
}
// Phase 10: DB-driven menus (shared `navigation` prop) with fallback.
const fallbackNav = [
    { label_en: 'Home', url: '/' }, { label_en: 'Examinations', url: '/examinations' },
    { label_en: 'Packages', url: '/packages' }, { label_en: 'Blog', url: '/blog' },
    { label_en: 'Notices', url: '/notices' }, { label_en: 'Resources', url: '/resources' },
];
const toItems = (items) => (items?.length ? items : fallbackNav)
    .filter((i) => !['/login', '/register'].includes(i.url))
    .map((i) => ({ label: i.label_en, label_ne: i.label_ne, href: i.url, target: i.target || '_self', children: i.children || [] }));
const navItems = computed(() => toItems(page.props.navigation?.header));
const mobileItems = computed(() => toItems(page.props.navigation?.mobile?.length ? page.props.navigation.mobile : page.props.navigation?.header));
const footerItems = computed(() => toItems(page.props.navigation?.footer));

function isActive(item) {
    return typeof window !== 'undefined' && (window.location.pathname === item.href
        || (item.href !== '/' && window.location.pathname.startsWith(item.href)));
}
</script>

<template>
    <div class="flex min-h-screen flex-col bg-white">
        <header class="sticky top-0 z-40 border-b border-line bg-white/95 backdrop-blur">
            <div class="mx-auto flex min-h-[68px] w-full max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <AppLogo href="/" />

                <nav class="hidden items-center gap-1 md:flex" aria-label="Main navigation">
                    <Link
                        v-for="item in navItems"
                        :key="item.href + item.label" :target="item.target"
                        :href="item.href"
                        class="flex min-h-[44px] items-center rounded-xl px-4 text-[15px] font-semibold transition"
                        :class="isActive(item) ? 'text-primary' : 'text-heading hover:text-primary'"
                        :aria-current="isActive(item) ? 'page' : undefined"
                    >
                        {{ item.label }}
                    </Link>
                </nav>

                <div class="hidden items-center gap-2 md:flex">
                    <template v-if="authUser">
                        <Link :href="dashboardHref" class="inline-flex min-h-[44px] items-center rounded-xl bg-primary px-5 text-[15px] font-semibold text-white transition hover:bg-primary-dark">
                            Dashboard
                        </Link>
                        <button type="button" class="inline-flex min-h-[44px] items-center rounded-xl px-4 text-[15px] font-semibold text-heading hover:text-primary" @click="logout">
                            Log out
                        </button>
                    </template>
                    <template v-else>
                        <Link :href="route('login')" class="inline-flex min-h-[44px] items-center rounded-xl px-4 text-[15px] font-semibold text-heading hover:text-primary">
                            Log in
                        </Link>
                        <Link :href="route('register')" class="inline-flex min-h-[44px] items-center rounded-xl bg-primary px-5 text-[15px] font-semibold text-white transition hover:bg-primary-dark">
                            Register
                        </Link>
                    </template>
                </div>

                <button
                    type="button"
                    class="flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl text-heading hover:bg-surface md:hidden"
                    :aria-expanded="mobileOpen"
                    aria-label="Toggle menu"
                    @click="mobileOpen = !mobileOpen"
                >
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path v-if="!mobileOpen" d="M4 7h16M4 12h16M4 17h16" stroke-linecap="round" />
                        <path v-else d="M6 6l12 12M18 6L6 18" stroke-linecap="round" />
                    </svg>
                </button>
            </div>

            <nav v-if="mobileOpen" class="border-t border-line px-4 py-3 md:hidden" aria-label="Mobile navigation">
                <Link
                    v-for="item in mobileItems"
                    :key="item.href + item.label" :target="item.target"
                    :href="item.href"
                    class="flex min-h-[44px] items-center rounded-xl px-3 text-[15px] font-semibold"
                    :class="isActive(item) ? 'bg-primary-light/40 text-primary-dark' : 'text-heading'"
                    @click="mobileOpen = false"
                >
                    {{ item.label }}
                </Link>
                <div class="mt-2 border-t border-line pt-2">
                    <template v-if="authUser">
                        <Link :href="dashboardHref" class="flex min-h-[44px] items-center rounded-xl px-3 text-[15px] font-semibold text-primary" @click="mobileOpen = false">
                            Dashboard
                        </Link>
                        <button type="button" class="flex min-h-[44px] w-full items-center rounded-xl px-3 text-left text-[15px] font-semibold text-heading" @click="logout">
                            Log out
                        </button>
                    </template>
                    <template v-else>
                        <Link :href="route('login')" class="flex min-h-[44px] items-center rounded-xl px-3 text-[15px] font-semibold text-heading" @click="mobileOpen = false">
                            Log in
                        </Link>
                        <Link :href="route('register')" class="flex min-h-[44px] items-center rounded-xl px-3 text-[15px] font-semibold text-primary" @click="mobileOpen = false">
                            Register
                        </Link>
                    </template>
                </div>
            </nav>
        </header>

        <main class="flex-1">
            <div v-if="flashSuccess || flashError" class="mx-auto w-full max-w-7xl px-4 pt-4 sm:px-6 lg:px-8">
                <AppAlert v-if="flashSuccess" variant="success" dismissible>{{ flashSuccess }}</AppAlert>
                <AppAlert v-if="flashError" variant="error" dismissible>{{ flashError }}</AppAlert>
            </div>
            <slot />
        </main>

        <footer class="border-t border-line bg-surface">
            <div class="mx-auto grid w-full max-w-7xl gap-8 px-4 py-10 sm:px-6 md:grid-cols-3 lg:px-8">
                <div>
                    <AppLogo href="/" />
                    <p class="mt-3 max-w-xs text-sm">
                        Nepal's online examination and learning platform. Learn smart, practise with purpose,
                        and walk into your exam with confidence.
                    </p>
                </div>
                <nav aria-label="Footer navigation">
                    <h4 class="mb-3">Platform</h4>
                    <ul class="space-y-1">
                        <li v-for="item in footerItems" :key="item.href + item.label">
                            <Link :href="item.href" class="inline-flex min-h-[44px] items-center text-sm font-medium text-heading hover:text-primary">
                                {{ item.label }}
                            </Link>
                        </li>
                    </ul>
                </nav>
                <div>
                    <h4 class="mb-3">परीक्षा मन्त्र</h4>
                    <p class="text-sm">
                        Built for students, teachers and institutions across Nepal — in English and Nepali Unicode.
                    </p>
                </div>
            </div>
            <div class="border-t border-line py-4 text-center text-[13px]">
                © {{ new Date().getFullYear() }} ParikshyaMantra. All rights reserved.
            </div>
        </footer>
    </div>
</template>
