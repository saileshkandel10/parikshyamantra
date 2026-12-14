<script setup>
import { computed, inject, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppLogo from '@/Components/AppLogo.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppAlert from '@/Components/AppAlert.vue';
import SidebarNav from '@/Components/SidebarNav.vue';
import AppIcon from '@/Components/AppIcon.vue';

defineProps({
    areaLabel: { type: String, required: true },
    navItems: { type: Array, required: true },
});

const page = usePage();
const route = inject('route');
const drawerOpen = ref(false);
const userMenuOpen = ref(false);

const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);
const authUser = computed(() => page.props.auth?.user);
const portals = computed(() => authUser.value?.portals ?? []);

function logout() {
    router.post(route('logout'));
}
</script>

<template>
    <div class="min-h-screen bg-surface">
        <!-- Mobile drawer -->
        <div v-if="drawerOpen" class="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" :aria-label="`${areaLabel} menu`">
            <div class="absolute inset-0 bg-heading/50" @click="drawerOpen = false" />
            <aside class="relative flex h-full w-72 max-w-[85vw] flex-col bg-white shadow-xl">
                <div class="flex items-center justify-between border-b border-line px-4 py-3">
                    <AppLogo href="/" />
                    <button
                        type="button"
                        class="flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl text-heading hover:bg-surface"
                        aria-label="Close menu"
                        @click="drawerOpen = false"
                    >
                        <AppIcon name="x" class="h-5 w-5" />
                    </button>
                </div>
                <div class="flex-1 overflow-y-auto px-3 py-4">
                    <AppBadge class="mb-3">{{ areaLabel }}</AppBadge>
                    <SidebarNav :items="navItems" @navigate="drawerOpen = false" />
                    <div v-if="portals.length > 1" class="mt-6 border-t border-line pt-4">
                        <p class="px-3.5 pb-2 text-[12px] font-bold uppercase tracking-wide text-body">Switch portal</p>
                        <Link
                            v-for="portal in portals"
                            :key="portal.key"
                            :href="portal.href"
                            class="flex min-h-[44px] items-center gap-3 rounded-xl px-3.5 text-[15px] font-medium text-heading hover:bg-primary-light/35"
                            @click="drawerOpen = false"
                        >
                            <AppIcon name="layers" class="h-5 w-5 shrink-0 text-primary" />{{ portal.label }}
                        </Link>
                    </div>
                </div>
                <div class="space-y-1 border-t border-line px-3 py-3">
                    <Link :href="route('profile.show')" class="flex min-h-[44px] items-center gap-3 rounded-xl px-3.5 text-sm font-semibold text-heading hover:bg-surface" @click="drawerOpen = false">
                        <AppIcon name="user" class="h-5 w-5 shrink-0 text-primary" />My profile
                    </Link>
                    <button type="button" class="flex min-h-[44px] w-full items-center gap-3 rounded-xl px-3.5 text-left text-sm font-semibold text-red-600 hover:bg-red-50" @click="logout">
                        <AppIcon name="logout" class="h-5 w-5 shrink-0" />Log out
                    </button>
                </div>
            </aside>
        </div>

        <div class="mx-auto flex w-full max-w-[1440px]">
            <!-- Desktop sidebar -->
            <aside class="sticky top-0 hidden h-screen w-64 shrink-0 flex-col border-r border-line bg-white lg:flex">
                <div class="border-b border-line px-4 py-3">
                    <AppLogo href="/" />
                </div>
                <div class="flex-1 overflow-y-auto px-3 py-4">
                    <AppBadge class="mb-3">{{ areaLabel }}</AppBadge>
                    <SidebarNav :items="navItems" />
                    <div v-if="portals.length > 1" class="mt-6 border-t border-line pt-4">
                        <p class="px-3.5 pb-2 text-[12px] font-bold uppercase tracking-wide text-body">Switch portal</p>
                        <Link
                            v-for="portal in portals"
                            :key="portal.key"
                            :href="portal.href"
                            class="flex min-h-[44px] items-center gap-3 rounded-xl px-3.5 text-[15px] font-medium text-heading hover:bg-primary-light/35 hover:text-primary-dark"
                        >
                            <AppIcon name="layers" class="h-5 w-5 shrink-0 text-primary" />{{ portal.label }}
                        </Link>
                    </div>
                </div>
                <div class="border-t border-line px-4 py-3">
                    <Link href="/" class="inline-flex min-h-[44px] items-center gap-2 text-sm font-semibold text-primary">
                        <AppIcon name="arrow-left" class="h-4 w-4" />Back to website
                    </Link>
                </div>
            </aside>

            <div class="min-w-0 flex-1">
                <header class="sticky top-0 z-40 flex min-h-[64px] items-center justify-between gap-3 border-b border-line bg-white/95 px-4 backdrop-blur sm:px-6">
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl text-heading hover:bg-surface lg:hidden"
                            aria-label="Open menu"
                            @click="drawerOpen = true"
                        >
                            <AppIcon name="menu" class="h-6 w-6" />
                        </button>
                        <span class="text-[15px] font-semibold text-heading">{{ areaLabel }}</span>
                    </div>

                    <div v-if="authUser" class="relative">
                        <button
                            type="button"
                            class="flex min-h-[44px] items-center gap-2.5 rounded-xl px-2 py-1 text-left hover:bg-surface"
                            :aria-expanded="userMenuOpen"
                            aria-haspopup="menu"
                            @click="userMenuOpen = !userMenuOpen"
                        >
                            <img v-if="authUser.avatar_url" :src="authUser.avatar_url" alt="" class="h-9 w-9 rounded-full object-cover" />
                            <span v-else class="flex h-9 w-9 items-center justify-center rounded-full bg-primary text-sm font-bold text-white">
                                {{ authUser.name.charAt(0).toUpperCase() }}
                            </span>
                            <span class="hidden max-w-[180px] sm:block">
                                <span class="block truncate text-sm font-semibold text-heading">{{ authUser.name }}</span>
                                <span class="block truncate text-[12px]">{{ authUser.roles.join(', ') }}</span>
                            </span>
                            <AppIcon name="chevron-down" class="h-4 w-4 text-body transition-transform duration-200" :class="userMenuOpen ? 'rotate-180' : ''" />
                        </button>

                        <div
                            v-if="userMenuOpen"
                            class="absolute right-0 z-50 mt-2 w-60 rounded-2xl border border-line bg-white p-2 shadow-xl"
                            role="menu"
                        >
                            <div class="border-b border-line px-3 py-2.5">
                                <p class="truncate text-sm font-semibold text-heading">{{ authUser.name }}</p>
                                <p class="truncate text-[13px]">{{ authUser.email }}</p>
                            </div>
                            <Link :href="route('profile.show')" class="flex min-h-[44px] items-center gap-2.5 rounded-xl px-3 text-sm font-medium text-heading hover:bg-surface" role="menuitem" @click="userMenuOpen = false">
                                <AppIcon name="user" class="h-[18px] w-[18px] text-primary" />My profile
                            </Link>
                            <Link href="/" class="flex min-h-[44px] items-center gap-2.5 rounded-xl px-3 text-sm font-medium text-heading hover:bg-surface" role="menuitem" @click="userMenuOpen = false">
                                <AppIcon name="globe" class="h-[18px] w-[18px] text-primary" />Public website
                            </Link>
                            <button type="button" class="flex min-h-[44px] w-full items-center gap-2.5 rounded-xl px-3 text-left text-sm font-semibold text-red-600 hover:bg-red-50" role="menuitem" @click="logout">
                                <AppIcon name="logout" class="h-[18px] w-[18px]" />Log out
                            </button>
                        </div>
                    </div>
                </header>

                <main class="mx-auto w-full max-w-6xl px-4 py-6 sm:px-6 sm:py-8">
                    <AppAlert v-if="flashSuccess" variant="success" dismissible class="mb-4">{{ flashSuccess }}</AppAlert>
                    <AppAlert v-if="flashError" variant="error" dismissible class="mb-4">{{ flashError }}</AppAlert>
                    <slot />
                </main>
            </div>
        </div>
    </div>
</template>
