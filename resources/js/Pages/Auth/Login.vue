<script setup>
import { computed, inject, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import AppInput from '@/Components/AppInput.vue';
import AppButton from '@/Components/AppButton.vue';
import AppIcon from '@/Components/AppIcon.vue';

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

// Demo accounts panel — present only when the server enables demo
// mode (DEMO_ACCOUNTS_ENABLED); data comes from shared props.
const demo = computed(() => usePage().props.demo_accounts ?? null);
// Android APK download — shown only when ANDROID_APK_URL is configured.
const androidApkUrl = computed(() => usePage().props.androidApkUrl ?? null);
const androidApkMeta = computed(() => {
    const version = usePage().props.androidApkVersion;
    const size = usePage().props.androidApkSize;
    return [version ? `v${version}` : null, size].filter(Boolean).join(' · ');
});
const copied = ref(false);

function fillDemo(account) {
    form.email = account.email;
    form.password = demo.value.password;
    form.clearErrors();
}

async function copyDemoPassword() {
    try {
        await navigator.clipboard.writeText(demo.value.password);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    } catch {
        form.password = demo.value.password;
    }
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

        <a
            v-if="androidApkUrl"
            :href="androidApkUrl"
            class="mt-4 flex min-h-[52px] w-full items-center justify-center gap-2.5 rounded-xl border-[1.5px] border-primary/40 bg-primary-light/30 px-4 text-sm font-bold text-primary-dark transition hover:border-primary hover:bg-primary-light/60 focus:outline-none focus:ring-2 focus:ring-primary/40"
            download
        >
            <AppIcon name="android" class="h-5 w-5 shrink-0" />
            Download Android App (APK)
            <span v-if="androidApkMeta" class="text-xs font-semibold text-body">{{ androidApkMeta }}</span>
        </a>

        <section
            v-if="demo"
            class="mt-6 rounded-2xl border border-primary/25 bg-surface p-4"
            aria-label="Demo accounts"
        >
            <h2 class="text-sm font-bold text-heading">Demo accounts — for testing only</h2>
            <p class="mt-1 text-xs text-body">
                Tap an account to fill the login form, then press Log in.
                Shared demo password:
                <button
                    type="button"
                    class="font-mono font-semibold text-primary hover:text-primary-dark"
                    @click="copyDemoPassword"
                >
                    {{ demo.password }}
                </button>
                <span v-if="copied" class="font-semibold text-emerald-600">Copied</span>
            </p>
            <ul class="mt-3 space-y-1.5">
                <li v-for="account in demo.accounts" :key="account.email">
                    <button
                        type="button"
                        class="flex min-h-[44px] w-full flex-wrap items-center justify-between gap-x-3 gap-y-0.5 rounded-xl border border-line bg-white px-3 py-2 text-left transition hover:border-primary/50 hover:bg-primary-light/20 focus:outline-none focus:ring-2 focus:ring-primary/40"
                        @click="fillDemo(account)"
                    >
                        <span class="text-sm font-semibold text-heading">{{ account.label }}</span>
                        <span class="break-all text-xs text-body">{{ account.email }}</span>
                    </button>
                </li>
            </ul>
        </section>

        <p class="mt-6 text-center text-sm">
            New to ParikshyaMantra?
            <Link :href="route('register')" class="font-semibold text-primary hover:text-primary-dark">Create an account</Link>
        </p>
    </AuthLayout>
</template>
