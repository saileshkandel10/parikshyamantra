<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLogo from '@/Components/AppLogo.vue';
import AppButton from '@/Components/AppButton.vue';

const props = defineProps({
    status: { type: Number, default: 404 },
});

const content = computed(() => {
    const map = {
        403: { title: 'Access denied', text: 'You do not have permission to view this page.' },
        404: { title: 'Page not found', text: 'The page you are looking for does not exist or has been moved.' },
        419: { title: 'Session expired', text: 'Your session has expired. Please go back and try again.' },
        429: { title: 'Too many requests', text: 'Please wait a moment and try again.' },
        500: { title: 'Something went wrong', text: 'An unexpected error occurred. Our team has been notified through the logs.' },
        503: { title: 'Under maintenance', text: 'ParikshyaMantra is temporarily unavailable. Please check back shortly.' },
    };
    return map[props.status] ?? map[404];
});
</script>

<template>
    <Head :title="`${status} — ${content.title}`" />

    <div class="flex min-h-screen flex-col items-center justify-center bg-surface px-4 py-12 text-center">
        <AppLogo href="/" />
        <p class="mt-10 text-6xl font-bold text-primary">{{ status }}</p>
        <h1 class="mt-3">{{ content.title }}</h1>
        <p class="mt-3 max-w-md">{{ content.text }}</p>
        <AppButton href="/" variant="primary" size="lg" class="mt-8">Go to homepage</AppButton>
    </div>
</template>
