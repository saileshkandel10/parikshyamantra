<script setup>
import { inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppAlert from '@/Components/AppAlert.vue';
import AppModal from '@/Components/AppModal.vue';

defineProps({
    roles: { type: Array, required: true },
    permissions: { type: Array, required: true },
    canManage: { type: Boolean, default: false },
});

const route = inject('route');

const createOpen = ref(false);
const createForm = useForm({ name: '', permissions: [] });

const editRole = ref(null);
const editForm = useForm({ permissions: [] });

function toggle(list, value) {
    const index = list.indexOf(value);
    if (index === -1) list.push(value);
    else list.splice(index, 1);
}

function submitCreate() {
    createForm.post(route('admin.roles.store'), {
        preserveScroll: true,
        onSuccess: () => { createOpen.value = false; createForm.reset(); },
    });
}

function openEdit(role) {
    editRole.value = role;
    editForm.permissions = [...role.permissions];
    editForm.clearErrors();
}

function submitEdit() {
    editForm.put(route('admin.roles.update', editRole.value.id), {
        preserveScroll: true,
        onSuccess: () => { editRole.value = null; },
    });
}

function deleteRole(role) {
    if (window.confirm(`Delete the role "${role.name}"? This cannot be undone.`)) {
        router.delete(route('admin.roles.destroy', role.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Roles" />

    <AdminLayout>
        <PageHeader title="Roles" subtitle="System roles are seeded; custom roles can be added by a Super Admin.">
            <template v-if="canManage" #actions>
                <AppButton @click="createOpen = true">Create role</AppButton>
            </template>
        </PageHeader>

        <AppAlert v-if="!canManage" variant="info" class="mb-6">
            You can view roles, but only a Super Admin can create or change them.
        </AppAlert>

        <div class="grid gap-5 md:grid-cols-2">
            <AppCard v-for="role in roles" :key="role.id">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3>{{ role.name }}</h3>
                        <p class="mt-1 text-[13px]">
                            {{ role.users_count }} user{{ role.users_count === 1 ? '' : 's' }} ·
                            {{ role.permissions.length }} permissions
                        </p>
                    </div>
                    <AppBadge :variant="role.is_system ? 'primary' : 'secondary'">
                        {{ role.is_system ? 'System role' : 'Custom role' }}
                    </AppBadge>
                </div>

                <div class="mt-4 flex flex-wrap gap-1.5">
                    <AppBadge v-for="permission in role.permissions" :key="permission" variant="neutral">
                        {{ permission }}
                    </AppBadge>
                    <span v-if="role.permissions.length === 0" class="text-sm">No permissions.</span>
                </div>

                <div v-if="canManage" class="mt-5 flex flex-wrap gap-3">
                    <AppButton
                        v-if="!role.is_super_admin"
                        variant="outline"
                        size="sm"
                        @click="openEdit(role)"
                    >
                        Edit permissions
                    </AppButton>
                    <span v-else class="inline-flex min-h-[44px] items-center text-[13px] font-medium">
                        Super Admin always holds every permission.
                    </span>
                    <AppButton
                        v-if="!role.is_system"
                        variant="ghost"
                        size="sm"
                        @click="deleteRole(role)"
                    >
                        Delete role
                    </AppButton>
                </div>
            </AppCard>
        </div>

        <!-- Create role -->
        <AppModal v-model="createOpen" title="Create role">
            <form class="space-y-4" @submit.prevent="submitCreate">
                <AppInput v-model="createForm.name" label="Role name" required :error="createForm.errors.name" />
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-heading">Permissions</legend>
                    <div class="grid max-h-64 gap-2 overflow-y-auto pr-1 sm:grid-cols-2">
                        <label
                            v-for="permission in permissions"
                            :key="permission"
                            class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-line px-3 text-[13px] font-medium text-heading has-checked:border-primary has-checked:bg-primary-light/30"
                        >
                            <input
                                type="checkbox"
                                class="h-5 w-5 shrink-0 rounded border-line accent-[#5A4BDA]"
                                :checked="createForm.permissions.includes(permission)"
                                @change="toggle(createForm.permissions, permission)"
                            />
                            {{ permission }}
                        </label>
                    </div>
                </fieldset>
                <div class="flex flex-wrap gap-3">
                    <AppButton type="submit" :loading="createForm.processing">Create role</AppButton>
                    <AppButton variant="outline" @click="createOpen = false">Cancel</AppButton>
                </div>
            </form>
        </AppModal>

        <!-- Edit role permissions -->
        <AppModal
            :model-value="editRole !== null"
            :title="editRole ? `Permissions — ${editRole.name}` : 'Edit role'"
            @update:model-value="(value) => { if (!value) editRole = null; }"
        >
            <form v-if="editRole" class="space-y-4" @submit.prevent="submitEdit">
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-heading">Permissions</legend>
                    <div class="grid max-h-80 gap-2 overflow-y-auto pr-1 sm:grid-cols-2">
                        <label
                            v-for="permission in permissions"
                            :key="permission"
                            class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-line px-3 text-[13px] font-medium text-heading has-checked:border-primary has-checked:bg-primary-light/30"
                        >
                            <input
                                type="checkbox"
                                class="h-5 w-5 shrink-0 rounded border-line accent-[#5A4BDA]"
                                :checked="editForm.permissions.includes(permission)"
                                @change="toggle(editForm.permissions, permission)"
                            />
                            {{ permission }}
                        </label>
                    </div>
                    <p v-if="editForm.errors.permissions" role="alert" class="mt-2 text-[13px] font-medium text-red-600">
                        {{ editForm.errors.permissions }}
                    </p>
                </fieldset>
                <div class="flex flex-wrap gap-3">
                    <AppButton type="submit" :loading="editForm.processing">Save permissions</AppButton>
                    <AppButton variant="outline" @click="editRole = null">Cancel</AppButton>
                </div>
            </form>
        </AppModal>
    </AdminLayout>
</template>
