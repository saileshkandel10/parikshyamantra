<script setup>
import { inject } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import AppInput from '@/Components/AppInput.vue';
import AppButton from '@/Components/AppButton.vue';
import AppAlert from '@/Components/AppAlert.vue';

const route = inject('route');
const page = usePage();
const status = computed(() => page.props.flash?.status);

const form = useForm({ email: '' });

function submit() {
    form.post(route('password.email'));
}
</script>

<template>
    <Head title="Forgot password" />

    <AuthLayout title="Forgot your password?" subtitle="Enter your email and we will send you a password reset link.">
        <AppAlert v-if="status" variant="success" class="mb-4">{{ status }}</AppAlert>

        <form class="space-y-4" @submit.prevent="submit">
            <AppInput v-model="form.email" label="Email address" type="email" autocomplete="email" required :error="form.errors.email" />
            <AppButton type="submit" class="w-full" size="lg" :loading="form.processing">
                Email password reset link
            </AppButton>
        </form>

        <p class="mt-6 text-center text-sm">
            Remembered it?
            <Link :href="route('login')" class="font-semibold text-primary hover:text-primary-dark">Log in</Link>
        </p>
    </AuthLayout>
</template>
