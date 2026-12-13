<script setup>
import { computed, inject } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import AppButton from '@/Components/AppButton.vue';
import AppAlert from '@/Components/AppAlert.vue';

const props = defineProps({
    roles: { type: Array, default: () => [] },
    actorIsSuperAdmin: { type: Boolean, default: false },
});

const route = inject('route');

const form = useForm({
    name: '',
    email: '',
    phone: '',
    password: '',
    roles: ['Student'],
});

const assignableRoles = computed(() => props.roles.filter(
    (role) => props.actorIsSuperAdmin || !['Super Admin', 'Admin'].includes(role)
));

function toggleRole(role) {
    form.roles = form.roles.includes(role)
        ? form.roles.filter((item) => item !== role)
        : [...form.roles, role];
}

function submit() {
    form.post(route('admin.users.store'));
}
</script>

<template>
    <Head title="Create user" />

    <AdminLayout>
        <PageHeader title="Create user" subtitle="The new user must verify their email before using a portal." />

        <AppCard class="max-w-3xl">
            <form class="space-y-4" @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-2">
                    <AppInput v-model="form.name" label="Full name" required :error="form.errors.name" />
                    <AppInput v-model="form.email" label="Email address" type="email" required :error="form.errors.email" />
                    <AppInput v-model="form.phone" label="Mobile number (optional)" type="tel" placeholder="98XXXXXXXX" :error="form.errors.phone" />
                    <AppInput
                        v-model="form.password"
                        label="Temporary password"
                        type="password"
                        autocomplete="new-password"
                        hint="Share it securely; the user should change it after first login."
                        required
                        :error="form.errors.password"
                    />
                </div>

                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-heading">Roles</legend>
                    <AppAlert v-if="!actorIsSuperAdmin" variant="info" class="mb-3">
                        Only a Super Admin can assign Super Admin or Admin roles.
                    </AppAlert>
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        <label
                            v-for="role in assignableRoles"
                            :key="role"
                            class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-line px-3.5 text-sm font-medium text-heading has-checked:border-primary has-checked:bg-primary-light/30"
                        >
                            <input
                                type="checkbox"
                                class="h-5 w-5 rounded border-line accent-[#5A4BDA]"
                                :checked="form.roles.includes(role)"
                                @change="toggleRole(role)"
                            />
                            {{ role }}
                        </label>
                    </div>
                    <p v-if="form.errors.roles" role="alert" class="mt-2 text-[13px] font-medium text-red-600">
                        {{ form.errors.roles }}
                    </p>
                </fieldset>

                <div class="flex flex-wrap gap-3">
                    <AppButton type="submit" :loading="form.processing">Create user</AppButton>
                    <AppButton variant="outline" :href="route('admin.users.index')">Cancel</AppButton>
                </div>
            </form>
        </AppCard>

        <p class="mt-5 text-sm">
            <Link :href="route('admin.users.index')" class="font-semibold text-primary">← Back to users</Link>
        </p>
    </AdminLayout>
</template>
