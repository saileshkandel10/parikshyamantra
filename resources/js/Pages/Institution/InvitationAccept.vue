<script setup>
import { inject } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import AppBadge from '@/Components/AppBadge.vue';

const props = defineProps({
    token: { type: String, required: true },
    invitation: { type: Object, required: true },
    accountExists: { type: Boolean, default: false },
    signedInAs: { type: String, default: null },
});
const route = inject('route');
const form = useForm({ name: '', phone: '', password: '', password_confirmation: '' });
const pending = props.invitation.status === 'pending';
const sameAccount = props.signedInAs && props.signedInAs.toLowerCase() === props.invitation.email.toLowerCase();

function accept() {
    form.post(route('institution.invitations.accept', props.token));
}
</script>

<template>
    <Head title="Institution invitation" />
    <PublicLayout>
        <div class="mx-auto max-w-xl px-4 py-10 sm:py-14">
            <AppCard>
                <AppBadge>Invitation</AppBadge>
                <h1 class="mt-3 text-[clamp(24px,3vw,32px)]">Join {{ invitation.organization.name }}</h1>
                <p class="mt-2 text-sm text-body">
                    You were invited as <strong class="capitalize text-heading">{{ invitation.membership_role }}</strong>
                    <span v-if="invitation.role_name"> with the {{ invitation.role_name }} role</span>
                    for <strong class="text-heading">{{ invitation.email }}</strong>.
                    One account works across every institution — no duplicate login.
                </p>

                <div v-if="!pending" class="mt-6 rounded-xl bg-surface p-4 text-sm text-body">
                    This invitation is {{ invitation.status }} and can no longer be accepted.
                    Ask the institution to send a new invitation.
                </div>

                <template v-else-if="signedInAs && sameAccount">
                    <p class="mt-6 text-sm text-body">You are signed in as {{ signedInAs }}.</p>
                    <AppButton class="mt-4" :loading="form.processing" @click="accept">Accept invitation</AppButton>
                </template>

                <div v-else-if="signedInAs && !sameAccount" class="mt-6 rounded-xl bg-surface p-4 text-sm text-body">
                    You are signed in as {{ signedInAs }}, but this invitation is for {{ invitation.email }}.
                    Log out and sign in with the invited account, then open this link again.
                </div>

                <template v-else-if="accountExists">
                    <p class="mt-6 text-sm text-body">
                        An account with this email already exists. Sign in, then open this invitation link again to attach the membership.
                    </p>
                    <AppButton class="mt-4" :href="route('login')">Sign in</AppButton>
                </template>

                <form v-else class="mt-6 grid gap-4" @submit.prevent="accept">
                    <AppInput v-model="form.name" label="Full name" required autocomplete="name" :error="form.errors.name" />
                    <AppInput :model-value="invitation.email" label="Email" type="email" disabled />
                    <AppInput v-model="form.phone" label="Phone (optional)" autocomplete="tel" :error="form.errors.phone" />
                    <AppInput v-model="form.password" label="Password" type="password" required autocomplete="new-password" :error="form.errors.password" />
                    <AppInput v-model="form.password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" />
                    <AppButton type="submit" :loading="form.processing">Create account & join</AppButton>
                    <p class="text-sm text-body">
                        Already have an account?
                        <Link :href="route('login')" class="font-semibold text-primary">Sign in</Link>
                        and open this link again.
                    </p>
                </form>
            </AppCard>
        </div>
    </PublicLayout>
</template>
