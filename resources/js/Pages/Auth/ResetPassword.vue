<script setup>
import { inject } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import AppInput from '@/Components/AppInput.vue';
import AppButton from '@/Components/AppButton.vue';

const props = defineProps({
    token: { type: String, required: true },
    email: { type: String, default: '' },
});

const route = inject('route');

const form = useForm({
    token: props.token,
    email: props.email ?? '',
    password: '',
    password_confirmation: '',
});

function submit() {
    form.post(route('password.update'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <Head title="Reset password" />

    <AuthLayout title="Reset your password" subtitle="Choose a new password for your account.">
        <form class="space-y-4" @submit.prevent="submit">
            <AppInput v-model="form.email" label="Email address" type="email" autocomplete="email" required :error="form.errors.email" />
            <AppInput
                v-model="form.password"
                label="New password"
                type="password"
                autocomplete="new-password"
                hint="At least 8 characters with mixed case and a number."
                required
                :error="form.errors.password"
            />
            <AppInput
                v-model="form.password_confirmation"
                label="Confirm new password"
                type="password"
                autocomplete="new-password"
                required
            />
            <AppButton type="submit" class="w-full" size="lg" :loading="form.processing">
                Reset password
            </AppButton>
        </form>
    </AuthLayout>
</template>
