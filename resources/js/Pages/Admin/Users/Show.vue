<script setup>
import { computed, inject, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppAlert from '@/Components/AppAlert.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppModal from '@/Components/AppModal.vue';

const props = defineProps({
    managedUser: { type: Object, required: true },
    roles: { type: Array, default: () => [] },
    loginHistory: { type: Object, required: true },
    abilities: { type: Object, required: true },
});

const route = inject('route');
const suspendOpen = ref(false);

const profileForm = useForm({
    name: props.managedUser.name,
    email: props.managedUser.email,
    phone: props.managedUser.phone ?? '',
});

const rolesForm = useForm({
    roles: [...props.managedUser.roles],
});

const suspendForm = useForm({ reason: '' });

const assignableRoles = computed(() => props.roles.filter(
    (role) => props.abilities.actorIsSuperAdmin || !['Super Admin', 'Admin'].includes(role)
));

function toggleRole(role) {
    rolesForm.roles = rolesForm.roles.includes(role)
        ? rolesForm.roles.filter((item) => item !== role)
        : [...rolesForm.roles, role];
}

function submitProfile() {
    profileForm.patch(route('admin.users.update', props.managedUser.id), { preserveScroll: true });
}

function submitRoles() {
    rolesForm.put(route('admin.users.roles.update', props.managedUser.id), { preserveScroll: true });
}

function submitSuspend() {
    suspendForm.post(route('admin.users.suspend', props.managedUser.id), {
        preserveScroll: true,
        onSuccess: () => { suspendOpen.value = false; suspendForm.reset(); },
    });
}

function activate() {
    router.post(route('admin.users.activate', props.managedUser.id), {}, { preserveScroll: true });
}

function formatDate(value) {
    return value ? new Date(value).toLocaleString() : '—';
}
</script>

<template>
    <Head :title="`User — ${managedUser.name}`" />

    <AdminLayout>
        <PageHeader :title="managedUser.name" :subtitle="managedUser.email">
            <template #actions>
                <AppBadge :variant="managedUser.status === 'active' ? 'success' : 'accent'" class="capitalize">
                    {{ managedUser.status }}
                </AppBadge>
                <AppButton
                    v-if="abilities.suspend && managedUser.status === 'active' && !abilities.isSelf"
                    variant="outline"
                    @click="suspendOpen = true"
                >
                    Suspend user
                </AppButton>
                <AppButton
                    v-if="abilities.suspend && managedUser.status === 'suspended' && !abilities.isSelf"
                    @click="activate"
                >
                    Activate user
                </AppButton>
            </template>
        </PageHeader>

        <AppAlert v-if="managedUser.status === 'suspended'" variant="warning" title="Account suspended" class="mb-6">
            {{ managedUser.suspension_reason ?? 'No reason recorded.' }}
            <span v-if="managedUser.suspended_at">· Since {{ formatDate(managedUser.suspended_at) }}</span>
        </AppAlert>

        <div class="mb-6 flex flex-wrap gap-2">
            <AppBadge v-for="role in managedUser.roles" :key="role">{{ role }}</AppBadge>
            <AppBadge :variant="managedUser.email_verified ? 'success' : 'accent'">
                {{ managedUser.email_verified ? 'Email verified' : 'Email not verified' }}
            </AppBadge>
            <AppBadge :variant="managedUser.phone_verified ? 'success' : 'neutral'">
                {{ managedUser.phone ? (managedUser.phone_verified ? 'Mobile verified' : 'Mobile not verified') : 'No mobile' }}
            </AppBadge>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <AppCard>
                <template #header><h3>Account details</h3></template>
                <form v-if="abilities.update" class="space-y-4" @submit.prevent="submitProfile">
                    <AppInput v-model="profileForm.name" label="Full name" required :error="profileForm.errors.name" />
                    <AppInput v-model="profileForm.email" label="Email address" type="email" required :error="profileForm.errors.email" />
                    <AppInput v-model="profileForm.phone" label="Mobile number" type="tel" placeholder="98XXXXXXXX" :error="profileForm.errors.phone" />
                    <AppButton type="submit" :loading="profileForm.processing">Save details</AppButton>
                </form>
                <dl v-else class="space-y-2.5 text-sm">
                    <div class="flex justify-between gap-4"><dt class="font-medium">Name</dt><dd class="text-heading">{{ managedUser.name }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="font-medium">Email</dt><dd class="text-heading">{{ managedUser.email }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="font-medium">Mobile</dt><dd class="text-heading">{{ managedUser.phone ?? '—' }}</dd></div>
                </dl>

                <dl class="mt-6 space-y-2 border-t border-line pt-4 text-sm">
                    <div class="flex justify-between gap-4"><dt class="font-medium">Member since</dt><dd class="text-heading">{{ formatDate(managedUser.created_at) }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="font-medium">Last login</dt><dd class="text-heading">{{ formatDate(managedUser.last_login_at) }}</dd></div>
                </dl>

                <div v-if="managedUser.organizations.length" class="mt-5 border-t border-line pt-4">
                    <h4 class="mb-2">Organizations</h4>
                    <ul class="space-y-2 text-sm">
                        <li v-for="org in managedUser.organizations" :key="org.id" class="flex justify-between gap-3">
                            <span class="font-medium text-heading">{{ org.name }}</span>
                            <AppBadge class="capitalize">{{ org.membership_role }}</AppBadge>
                        </li>
                    </ul>
                </div>
            </AppCard>

            <AppCard>
                <template #header><h3>Roles</h3></template>
                <form v-if="abilities.assignRoles" @submit.prevent="submitRoles">
                    <AppAlert v-if="!abilities.actorIsSuperAdmin" variant="info" class="mb-3">
                        Only a Super Admin can assign or remove Super Admin and Admin roles.
                    </AppAlert>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label
                            v-for="role in assignableRoles"
                            :key="role"
                            class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-line px-3.5 text-sm font-medium text-heading has-checked:border-primary has-checked:bg-primary-light/30"
                        >
                            <input
                                type="checkbox"
                                class="h-5 w-5 rounded border-line accent-[#5A4BDA]"
                                :checked="rolesForm.roles.includes(role)"
                                @change="toggleRole(role)"
                            />
                            {{ role }}
                        </label>
                    </div>
                    <p v-if="rolesForm.errors.roles" role="alert" class="mt-2 text-[13px] font-medium text-red-600">
                        {{ rolesForm.errors.roles }}
                    </p>
                    <AppButton type="submit" class="mt-4" :loading="rolesForm.processing">Save roles</AppButton>
                </form>
                <p v-else class="text-sm">You do not have permission to change this user's roles.</p>
            </AppCard>
        </div>

        <AppCard class="mt-6">
            <template #header><h3>Login history</h3></template>
            <AppEmptyState
                v-if="loginHistory.data.length === 0"
                title="No login history"
                description="Sign-in attempts for this user will appear here."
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
            <Link :href="route('admin.users.index')" class="font-semibold text-primary">← Back to users</Link>
        </p>

        <AppModal v-model="suspendOpen" title="Suspend this user?">
            <p class="text-sm">
                {{ managedUser.name }} will be signed out immediately and cannot log in until reactivated.
            </p>
            <form class="mt-4 space-y-4" @submit.prevent="submitSuspend">
                <AppTextarea
                    v-model="suspendForm.reason"
                    label="Reason for suspension"
                    required
                    :error="suspendForm.errors.reason"
                />
                <div class="flex flex-wrap gap-3">
                    <AppButton type="submit" variant="accent" :loading="suspendForm.processing">
                        Suspend user
                    </AppButton>
                    <AppButton variant="outline" @click="suspendOpen = false">Cancel</AppButton>
                </div>
            </form>
        </AppModal>
    </AdminLayout>
</template>
