<script setup>
import { inject } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import AppInput from '@/Components/AppInput.vue';
import AppButton from '@/Components/AppButton.vue';

const route = inject('route');

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

function submit() {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head title="Log in" />

    <AuthLayout title="Welcome back" subtitle="Log in to your ParikshyaMantra account.">
        <form class="space-y-4" @submit.prevent="submit">
            <AppInput
                v-model="form.email"
                label="Email address"
                type="email"
                autocomplete="email"
                required
                :error="form.errors.email"
            />
            <AppInput
                v-model="form.password"
                label="Password"
                type="password"
                autocomplete="current-password"
                required
                :error="form.errors.password"
            />

            <div class="flex flex-wrap items-center justify-between gap-3">
                <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm font-medium text-heading">
                    <input v-model="form.remember" type="checkbox" class="h-5 w-5 rounded border-line accent-[#5A4BDA]" />
                    Remember me
                </label>
                <Link :href="route('password.request')" class="inline-flex min-h-[44px] items-center text-sm font-semibold text-primary hover:text-primary-dark">
                    Forgot password?
                </Link>
            </div>

            <AppButton type="submit" class="w-full" size="lg" :loading="form.processing">
                Log in
            </AppButton>
        </form>

        <p class="mt-6 text-center text-sm">
            New to ParikshyaMantra?
            <Link :href="route('register')" class="font-semibold text-primary hover:text-primary-dark">Create an account</Link>
        </p>
    </AuthLayout>
</template>
