<script setup>
import { computed, inject } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import AppButton from '@/Components/AppButton.vue';
import AppAlert from '@/Components/AppAlert.vue';

defineProps({
    email: { type: String, required: true },
});

const route = inject('route');
const page = usePage();
const linkSent = computed(() => page.props.flash?.status === 'verification-link-sent');

function resend() {
    router.post(route('verification.send'));
}

function logout() {
    router.post(route('logout'));
}
</script>

<template>
    <Head title="Verify your email" />

    <AuthLayout title="Verify your email" :subtitle="`We sent a verification link to ${email}. Click it to activate your portal access.`">
        <AppAlert v-if="linkSent" variant="success" class="mb-4">
            A new verification link has been sent to your email address.
        </AppAlert>

        <p class="text-sm">
            Didn't receive the email? Check your spam folder, or request a new link below.
            You can still complete your <Link :href="route('profile.show')" class="font-semibold text-primary">profile</Link>
            while verification is pending.
        </p>

        <div class="mt-6 space-y-3">
            <AppButton class="w-full" size="lg" @click="resend">
                Resend verification email
            </AppButton>
            <button
                type="button"
                class="flex min-h-[44px] w-full items-center justify-center text-sm font-semibold text-heading hover:text-primary"
                @click="logout"
            >
                Log out
            </button>
        </div>
    </AuthLayout>
</template>
