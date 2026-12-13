<script setup>
import { inject, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import AppInput from '@/Components/AppInput.vue';
import AppButton from '@/Components/AppButton.vue';
import AppAlert from '@/Components/AppAlert.vue';

defineProps({
    phone: { type: String, default: null },
    phoneVerified: { type: Boolean, default: false },
});

const route = inject('route');
const codeSent = ref(false);

const form = useForm({ code: '' });

function sendCode() {
    router.post(route('mobile.verification.send'), {}, {
        preserveScroll: true,
        onSuccess: () => { codeSent.value = true; },
    });
}

function submit() {
    form.post(route('mobile.verification.verify'));
}
</script>

<template>
    <Head title="Verify mobile number" />

    <AuthLayout title="Verify your mobile number">
        <AppAlert v-if="phoneVerified" variant="success" class="mb-4">
            Your mobile number {{ phone }} is verified.
        </AppAlert>

        <template v-else-if="!phone">
            <p class="text-sm">
                You have not added a mobile number yet. Add one from your profile, then return here to verify it.
            </p>
            <AppButton :href="route('profile.show')" class="mt-6 w-full" size="lg">
                Go to my profile
            </AppButton>
        </template>

        <template v-else>
            <p class="text-sm">
                We will send a 6-digit code by SMS to <strong class="text-heading">{{ phone }}</strong>.
                The code expires in 10 minutes.
            </p>

            <AppButton variant="outline" class="mt-5 w-full" @click="sendCode">
                {{ codeSent ? 'Resend code' : 'Send verification code' }}
            </AppButton>

            <form class="mt-5 space-y-4" @submit.prevent="submit">
                <AppInput
                    v-model="form.code"
                    label="Verification code"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    placeholder="6-digit code"
                    required
                    :error="form.errors.code"
                />
                <AppButton type="submit" class="w-full" size="lg" :loading="form.processing">
                    Verify mobile number
                </AppButton>
            </form>
        </template>

        <p class="mt-6 text-center text-sm">
            <Link :href="route('profile.show')" class="font-semibold text-primary hover:text-primary-dark">
                Back to my profile
            </Link>
        </p>
    </AuthLayout>
</template>
