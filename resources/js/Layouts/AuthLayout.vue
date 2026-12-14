<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppLogo from '@/Components/AppLogo.vue';
import AppAlert from '@/Components/AppAlert.vue';

defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);
const flashStatus = computed(() => page.props.flash?.status);
</script>

<template>
    <div class="flex min-h-screen flex-col bg-surface">
        <header class="mx-auto flex w-full max-w-7xl items-center justify-between px-4 py-4 sm:px-6 lg:px-8">
            <AppLogo href="/" img-class="h-20 sm:h-24" />
            <a href="/" class="inline-flex min-h-[44px] items-center text-sm font-semibold text-primary hover:text-primary-dark">
                ← Back to website
            </a>
        </header>

        <main class="flex flex-1 items-start justify-center px-4 pb-14 pt-4 sm:pt-8">
            <div class="w-full max-w-md">
                <AppAlert v-if="flashSuccess" variant="success" dismissible class="mb-4">{{ flashSuccess }}</AppAlert>
                <AppAlert v-if="flashError" variant="error" dismissible class="mb-4">{{ flashError }}</AppAlert>
                <AppAlert v-if="flashStatus" variant="info" dismissible class="mb-4">{{ flashStatus }}</AppAlert>

                <div class="rounded-3xl border border-line bg-white p-6 shadow-[0_8px_30px_rgba(27,33,36,0.06)] sm:p-8">
                    <h1 class="text-[clamp(24px,3vw,30px)]">{{ title }}</h1>
                    <p v-if="subtitle" class="mt-2 text-sm">{{ subtitle }}</p>
                    <div class="mt-6">
                        <slot />
                    </div>
                </div>

                <p class="mt-5 text-center text-[13px]">
                    परीक्षा मन्त्र · ParikshyaMantra — Nepal's examination &amp; learning platform
                </p>
            </div>
        </main>
    </div>
</template>
