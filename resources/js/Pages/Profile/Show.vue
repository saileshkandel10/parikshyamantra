<script setup>
import { inject, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AccountLayout from '@/Layouts/AccountLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';

const props = defineProps({
    profile: { type: Object, required: true },
    sessions: { type: Array, default: () => [] },
    loginHistory: { type: Object, required: true },
    notificationPreferences: { type: Object, default: () => ({}) },
});

const route = inject('route');

const profileForm = useForm({
    name: props.profile.name,
    email: props.profile.email,
    phone: props.profile.phone ?? '',
    avatar: null,
});

const avatarPreview = ref(props.profile.avatar_url);

function onAvatarChange(event) {
    const file = event.target.files[0] ?? null;
    profileForm.avatar = file;
    if (file) {
        avatarPreview.value = URL.createObjectURL(file);
    }
}

function submitProfile() {
    profileForm
        .transform((data) => ({ ...data, _method: 'patch' }))
        .post(route('profile.update'), { forceFormData: true, preserveScroll: true });
}

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

function submitPassword() {
    passwordForm.put(route('profile.password.update'), {
        preserveScroll: true,
        onSuccess: () => passwordForm.reset(),
    });
}

const prefForm = useForm({ preferences: JSON.parse(JSON.stringify(props.notificationPreferences || {})) });
function submitPreferences() {
    prefForm.put(route('profile.notification-preferences'), { preserveScroll: true });
}
function revokeSession(session) {
    router.delete(route('profile.sessions.destroy', session.id), { preserveScroll: true });
}

function revokeOtherSessions() {
    router.delete(route('profile.sessions.destroy-others'), { preserveScroll: true });
}

function formatDate(value) {
    return value ? new Date(value).toLocaleString() : '—';
}
</script>

<template>
    <Head title="My profile" />

    <AccountLayout>
        <PageHeader title="My profile" subtitle="Manage your account, security, sessions and login history." />

        <div class="mb-6 flex flex-wrap items-center gap-2">
            <AppBadge v-for="role in profile.roles" :key="role">{{ role }}</AppBadge>
            <AppBadge :variant="profile.email_verified ? 'success' : 'accent'">
                {{ profile.email_verified ? 'Email verified' : 'Email not verified' }}
            </AppBadge>
            <AppBadge :variant="profile.phone_verified ? 'success' : 'neutral'">
                {{ profile.phone ? (profile.phone_verified ? 'Mobile verified' : 'Mobile not verified') : 'No mobile number' }}
            </AppBadge>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <!-- Profile details -->
            <AppCard>
                <template #header><h3>Profile details</h3></template>
                <form class="space-y-4" @submit.prevent="submitProfile">
                    <div class="flex items-center gap-4">
                        <img v-if="avatarPreview" :src="avatarPreview" alt="Profile photo" class="h-16 w-16 rounded-full object-cover" />
                        <span v-else class="flex h-16 w-16 items-center justify-center rounded-full bg-primary text-xl font-bold text-white">
                            {{ profile.name.charAt(0).toUpperCase() }}
                        </span>
                        <div>
                            <label for="avatar" class="block text-sm font-semibold text-heading">Profile photo</label>
                            <input
                                id="avatar"
                                type="file"
                                accept="image/*"
                                class="mt-1 block w-full text-sm file:mr-3 file:min-h-[44px] file:rounded-xl file:border-0 file:bg-primary-light/50 file:px-4 file:font-semibold file:text-primary-dark"
                                @change="onAvatarChange"
                            />
                            <p v-if="profileForm.errors.avatar" role="alert" class="mt-1 text-[13px] font-medium text-red-600">
                                {{ profileForm.errors.avatar }}
                            </p>
                        </div>
                    </div>

                    <AppInput v-model="profileForm.name" label="Full name" autocomplete="name" required :error="profileForm.errors.name" />
                    <AppInput
                        v-model="profileForm.email"
                        label="Email address"
                        type="email"
                        autocomplete="email"
                        hint="Changing your email requires re-verification."
                        required
                        :error="profileForm.errors.email"
                    />
                    <AppInput
                        v-model="profileForm.phone"
                        label="Mobile number"
                        type="tel"
                        autocomplete="tel"
                        placeholder="98XXXXXXXX"
                        hint="Changing your mobile number resets its verification."
                        :error="profileForm.errors.phone"
                    />

                    <div class="flex flex-wrap gap-3">
                        <AppButton type="submit" :loading="profileForm.processing">Save profile</AppButton>
                        <AppButton v-if="profile.phone && !profile.phone_verified" variant="outline" :href="route('mobile.verification.show')">
                            Verify mobile
                        </AppButton>
                        <AppButton v-if="!profile.email_verified" variant="outline" :href="route('verification.notice')">
                            Verify email
                        </AppButton>
                    </div>
                </form>
            </AppCard>

            <!-- Password -->
            <AppCard>
                <template #header><h3>Change password</h3></template>
                <form class="space-y-4" @submit.prevent="submitPassword">
                    <AppInput
                        v-model="passwordForm.current_password"
                        label="Current password"
                        type="password"
                        autocomplete="current-password"
                        required
                        :error="passwordForm.errors.current_password"
                    />
                    <AppInput
                        v-model="passwordForm.password"
                        label="New password"
                        type="password"
                        autocomplete="new-password"
                        hint="At least 8 characters with mixed case and a number. Other sessions will be signed out."
                        required
                        :error="passwordForm.errors.password"
                    />
                    <AppInput
                        v-model="passwordForm.password_confirmation"
                        label="Confirm new password"
                        type="password"
                        autocomplete="new-password"
                        required
                    />
                    <AppButton type="submit" :loading="passwordForm.processing">Change password</AppButton>
                </form>

                <dl class="mt-6 space-y-2 border-t border-line pt-4 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="font-medium">Member since</dt>
                        <dd class="text-heading">{{ formatDate(profile.member_since) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="font-medium">Last login</dt>
                        <dd class="text-heading">{{ formatDate(profile.last_login_at) }}</dd>
                    </div>
                </dl>
            </AppCard>
        </div>

        <!-- Sessions -->
        <AppCard class="mt-6">
            <template #header>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3>Active sessions</h3>
                    <AppButton v-if="sessions.length > 1" variant="outline" size="sm" @click="revokeOtherSessions">
                        Sign out other sessions
                    </AppButton>
                </div>
            </template>

            <AppEmptyState
                v-if="sessions.length === 0"
                title="No stored sessions"
                description="Session records appear here when database sessions are active."
            />
            <ul v-else class="divide-y divide-line">
                <li v-for="session in sessions" :key="session.id" class="flex flex-wrap items-center justify-between gap-3 py-3.5">
                    <div class="min-w-0">
                        <p class="flex flex-wrap items-center gap-2 text-sm font-semibold text-heading">
                            {{ session.ip_address ?? 'Unknown IP' }}
                            <AppBadge v-if="session.is_current" variant="success">This device</AppBadge>
                        </p>
                        <p class="mt-0.5 truncate text-[13px]">{{ session.user_agent ?? 'Unknown device' }}</p>
                        <p class="text-[13px]">Last active {{ formatDate(session.last_activity) }}</p>
                    </div>
                    <AppButton v-if="!session.is_current" variant="ghost" size="sm" @click="revokeSession(session)">
                        Revoke
                    </AppButton>
                </li>
            </ul>
        </AppCard>

        <!-- Login history -->
        <AppCard class="mt-6">
            <template #header><h3>Notification preferences</h3></template>
            <p class="mb-4 text-sm">Choose how we notify you. System messages always arrive in-app and by email.</p>
            <form @submit.prevent="submitPreferences">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-line">
                            <th class="py-2 pr-4">Category</th><th class="px-3 py-2">In-app</th>
                            <th class="px-3 py-2">Email</th><th class="px-3 py-2">SMS</th></tr></thead>
                        <tbody>
                            <tr v-for="(pref, category) in prefForm.preferences" :key="category" class="border-b border-line capitalize">
                                <td class="py-2.5 pr-4 font-semibold text-heading">{{ category }}</td>
                                <td class="px-3 py-2.5"><input v-model="pref.in_app" type="checkbox" class="h-5 w-5 accent-[#5A4BDA]" :aria-label="`${category} in-app`" /></td>
                                <td class="px-3 py-2.5"><input v-model="pref.email" type="checkbox" class="h-5 w-5 accent-[#5A4BDA]" :aria-label="`${category} email`" /></td>
                                <td class="px-3 py-2.5"><input v-model="pref.sms" type="checkbox" class="h-5 w-5 accent-[#5A4BDA]" :aria-label="`${category} SMS`" /></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <AppButton type="submit" class="mt-4" :loading="prefForm.processing">Save preferences</AppButton>
            </form>
        </AppCard>

        <AppCard class="mt-6">
            <template #header><h3>Login history</h3></template>

            <AppEmptyState
                v-if="loginHistory.data.length === 0"
                title="No login history yet"
                description="Successful and failed sign-in attempts will be recorded here."
            />
            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[560px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-line text-[12px] uppercase tracking-wide">
                            <th class="py-2.5 pr-4 font-bold">When</th>
                            <th class="py-2.5 pr-4 font-bold">Result</th>
                            <th class="py-2.5 pr-4 font-bold">IP address</th>
                            <th class="py-2.5 font-bold">Device</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="entry in loginHistory.data" :key="entry.id">
                            <td class="py-3 pr-4 whitespace-nowrap">{{ formatDate(entry.created_at) }}</td>
                            <td class="py-3 pr-4">
                                <AppBadge :variant="entry.successful ? 'success' : 'accent'">
                                    {{ entry.successful ? 'Successful' : 'Failed' }}
                                </AppBadge>
                            </td>
                            <td class="py-3 pr-4">{{ entry.ip_address ?? '—' }}</td>
                            <td class="max-w-[260px] truncate py-3">{{ entry.user_agent ?? '—' }}</td>
                        </tr>
                    </tbody>
                </table>
                <AppPagination :links="loginHistory.links" class="mt-4" />
            </div>
        </AppCard>

        <p class="mt-6 text-sm">
            Want to teach or run an institution?
            <Link :href="route('applications.teacher.show')" class="font-semibold text-primary">Apply as a teacher</Link>
            or
            <Link :href="route('applications.institution.show')" class="font-semibold text-primary">register your institution</Link>.
        </p>
    </AccountLayout>
</template>
