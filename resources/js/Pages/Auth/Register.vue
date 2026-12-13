<script setup>
import { inject } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import AppInput from '@/Components/AppInput.vue';
import AppButton from '@/Components/AppButton.vue';

const route = inject('route');

const form = useForm({
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
    terms: false,
});

function submit() {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <Head title="Register" />

    <AuthLayout
        title="Create your account"
        subtitle="Start as a student. Teacher and institution access is granted after application review."
    >
        <form class="space-y-4" @submit.prevent="submit">
            <AppInput v-model="form.name" label="Full name" autocomplete="name" required :error="form.errors.name" />
            <AppInput v-model="form.email" label="Email address" type="email" autocomplete="email" required :error="form.errors.email" />
            <AppInput
                v-model="form.phone"
                label="Mobile number (optional)"
                type="tel"
                autocomplete="tel"
                placeholder="98XXXXXXXX"
                hint="Nepali mobile number. You can verify it later from your profile."
                :error="form.errors.phone"
            />
            <AppInput
                v-model="form.password"
                label="Password"
                type="password"
                autocomplete="new-password"
                hint="At least 8 characters with mixed case and a number."
                required
                :error="form.errors.password"
            />
            <AppInput
                v-model="form.password_confirmation"
                label="Confirm password"
                type="password"
                autocomplete="new-password"
                required
            />

            <div>
                <label class="flex cursor-pointer items-start gap-2.5 text-sm text-heading">
                    <input v-model="form.terms" type="checkbox" class="mt-0.5 h-5 w-5 shrink-0 rounded border-line accent-[#5A4BDA]" />
                    <span>I accept the platform terms and privacy policy.</span>
                </label>
                <p v-if="form.errors.terms" role="alert" class="mt-1.5 text-[13px] font-medium text-red-600">
                    {{ form.errors.terms }}
                </p>
            </div>

            <AppButton type="submit" class="w-full" size="lg" :loading="form.processing">
                Create account
            </AppButton>
        </form>

        <p class="mt-6 text-center text-sm">
            Already have an account?
            <Link :href="route('login')" class="font-semibold text-primary hover:text-primary-dark">Log in</Link>
        </p>
    </AuthLayout>
</template>
