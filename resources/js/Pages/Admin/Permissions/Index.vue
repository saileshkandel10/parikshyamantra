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
    permissions: { type: Array, required: true },
    canManage: { type: Boolean, default: false },
});

const route = inject('route');
const createOpen = ref(false);
const form = useForm({ name: '' });

function submit() {
    form.post(route('admin.permissions.store'), {
        preserveScroll: true,
        onSuccess: () => { createOpen.value = false; form.reset(); },
    });
}

function deletePermission(permission) {
    if (window.confirm(`Delete the permission "${permission.name}"?`)) {
        router.delete(route('admin.permissions.destroy', permission.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Permissions" />

    <AdminLayout>
        <PageHeader title="Permissions" subtitle="Capability names checked by policies and middleware across the platform.">
            <template v-if="canManage" #actions>
                <AppButton @click="createOpen = true">Create permission</AppButton>
            </template>
        </PageHeader>

        <AppAlert v-if="!canManage" variant="info" class="mb-6">
            You can view permissions, but only a Super Admin can create or delete them.
        </AppAlert>

        <AppCard :padded="false">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-line text-[12px] uppercase tracking-wide">
                            <th class="px-5 py-3.5 font-bold">Permission</th>
                            <th class="px-5 py-3.5 font-bold">Type</th>
                            <th class="px-5 py-3.5 font-bold">Roles</th>
                            <th class="px-5 py-3.5 font-bold">Direct users</th>
                            <th v-if="canManage" class="px-5 py-3.5 font-bold"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="permission in permissions" :key="permission.id">
                            <td class="px-5 py-3 font-mono text-[13px] font-semibold text-heading">{{ permission.name }}</td>
                            <td class="px-5 py-3">
                                <AppBadge :variant="permission.is_system ? 'primary' : 'secondary'">
                                    {{ permission.is_system ? 'System' : 'Custom' }}
                                </AppBadge>
                            </td>
                            <td class="px-5 py-3">{{ permission.roles_count }}</td>
                            <td class="px-5 py-3">{{ permission.users_count }}</td>
                            <td v-if="canManage" class="px-5 py-3 text-right">
                                <AppButton
                                    v-if="!permission.is_system"
                                    variant="ghost"
                                    size="sm"
                                    @click="deletePermission(permission)"
                                >
                                    Delete
                                </AppButton>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </AppCard>

        <AppModal v-model="createOpen" title="Create permission">
            <form class="space-y-4" @submit.prevent="submit">
                <AppInput
                    v-model="form.name"
                    label="Permission name"
                    placeholder="e.g. reports.export"
                    hint="Dotted lowercase capability name."
                    required
                    :error="form.errors.name"
                />
                <div class="flex flex-wrap gap-3">
                    <AppButton type="submit" :loading="form.processing">Create permission</AppButton>
                    <AppButton variant="outline" @click="createOpen = false">Cancel</AppButton>
                </div>
            </form>
        </AppModal>
    </AdminLayout>
</template>
