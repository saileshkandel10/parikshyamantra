<script setup>
import { inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import InstitutionLayout from '@/Layouts/InstitutionLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';

const props = defineProps({
    organization: { type: Object, required: true },
    members: { type: Array, default: () => [] },
    roles: { type: Array, default: () => [] },
    permissionCatalogue: { type: Object, default: () => ({}) },
    invitations: { type: Array, default: () => [] },
    canManageMembers: { type: Boolean, default: false },
    canManageRoles: { type: Boolean, default: false },
});
const route = inject('route');
const slug = props.organization.slug;

const inviteForm = useForm({ email: '', membership_role: 'staff', organization_role_id: '' });
function invite() {
    inviteForm.post(route('institution.org.invitations.store', slug), {
        preserveScroll: true, onSuccess: () => inviteForm.reset('email'),
    });
}

const editingRole = ref(null);
const roleForm = useForm({ name: '', permissions: [] });
function newRole() { editingRole.value = 'new'; roleForm.reset(); roleForm.permissions = []; }
function editRole(role) { editingRole.value = role.id; roleForm.name = role.name; roleForm.permissions = [...(role.permissions ?? [])]; }
function saveRole() {
    const url = editingRole.value === 'new'
        ? route('institution.org.roles.store', slug)
        : route('institution.org.roles.update', [slug, editingRole.value]);
    const method = editingRole.value === 'new' ? 'post' : 'patch';
    roleForm[method](url, { preserveScroll: true, onSuccess: () => { editingRole.value = null; } });
}
function deleteRole(role) {
    if (confirm(`Delete role "${role.name}"?`)) {
        router.delete(route('institution.org.roles.destroy', [slug, role.id]), { preserveScroll: true });
    }
}
function togglePermission(key) {
    const i = roleForm.permissions.indexOf(key);
    if (i >= 0) roleForm.permissions.splice(i, 1); else roleForm.permissions.push(key);
}

function changeMemberRole(member, roleId) {
    router.patch(route('institution.org.members.role', [slug, member.id]),
        { organization_role_id: roleId }, { preserveScroll: true });
}
function removeMember(member) {
    if (confirm(`Remove ${member.name} from this institution? Their account stays active.`)) {
        router.delete(route('institution.org.members.destroy', [slug, member.id]), { preserveScroll: true });
    }
}
function resend(invitation) {
    router.post(route('institution.org.invitations.resend', [slug, invitation.id]), {}, { preserveScroll: true });
}
function revoke(invitation) {
    if (confirm(`Revoke invitation for ${invitation.email}?`)) {
        router.delete(route('institution.org.invitations.destroy', [slug, invitation.id]), { preserveScroll: true });
    }
}
const fmtDate = (v) => (v ? new Date(v).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
</script>

<template>
    <Head :title="`${organization.name} members`" />
    <InstitutionLayout>
        <PageHeader title="Members & roles" subtitle="One account can belong to many institutions. Roles control what each member can do here." />

        <AppCard v-if="canManageMembers" class="mb-6">
            <template #header><h3>Invite by email</h3></template>
            <form class="grid gap-4 sm:grid-cols-4" @submit.prevent="invite">
                <AppInput v-model="inviteForm.email" label="Email" type="email" required :error="inviteForm.errors.email" />
                <AppSelect v-model="inviteForm.membership_role" label="Member type"
                    :options="[{ value: 'admin', label: 'Admin' }, { value: 'staff', label: 'Staff' }, { value: 'teacher', label: 'Teacher' }, { value: 'student', label: 'Student' }]" />
                <AppSelect v-model="inviteForm.organization_role_id" label="Role (optional)"
                    :options="[{ value: '', label: 'Default for type' }, ...roles.map((r) => ({ value: r.id, label: r.name }))]" />
                <div class="flex items-end"><AppButton type="submit" :loading="inviteForm.processing">Send invitation</AppButton></div>
            </form>
            <p class="mt-3 text-sm text-body">Existing accounts attach to the same login. New emails register once from the invitation link. Links expire in 7 days.</p>
        </AppCard>

        <AppCard class="mb-6" :padded="false">
            <template #header><h3>Members ({{ members.length }})</h3></template>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead><tr class="border-b border-line text-body">
                        <th class="px-5 py-3 font-semibold">Member</th>
                        <th class="px-5 py-3 font-semibold">Type</th>
                        <th class="px-5 py-3 font-semibold">Role</th>
                        <th class="px-5 py-3 font-semibold">Status</th>
                        <th v-if="canManageMembers" class="px-5 py-3 font-semibold">Actions</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="m in members" :key="m.id" class="border-b border-line last:border-0">
                            <td class="px-5 py-3">
                                <p class="font-semibold text-heading">{{ m.name }}</p>
                                <p class="text-body">{{ m.email }}</p>
                            </td>
                            <td class="px-5 py-3 capitalize">{{ m.membership_role }}</td>
                            <td class="px-5 py-3">
                                <select v-if="canManageMembers && m.membership_role !== 'owner'"
                                    class="min-h-[40px] rounded-lg border border-line bg-surface px-2 text-sm"
                                    :value="m.organization_role_id ?? ''"
                                    @change="changeMemberRole(m, $event.target.value)">
                                    <option v-for="r in roles" :key="r.id" :value="r.id">{{ r.name }}</option>
                                </select>
                                <span v-else>{{ m.role_name ?? '—' }}</span>
                            </td>
                            <td class="px-5 py-3"><AppBadge :variant="m.status === 'active' ? 'success' : 'neutral'">{{ m.status }}</AppBadge></td>
                            <td v-if="canManageMembers" class="px-5 py-3">
                                <button v-if="m.membership_role !== 'owner'" type="button"
                                    class="min-h-[40px] text-sm font-semibold text-red-600" @click="removeMember(m)">Remove</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </AppCard>

        <AppCard v-if="invitations.length" class="mb-6" :padded="false">
            <template #header><h3>Pending invitations</h3></template>
            <ul class="divide-y divide-line">
                <li v-for="inv in invitations" :key="inv.id" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                    <div>
                        <p class="text-sm font-semibold text-heading">{{ inv.email }}</p>
                        <p class="text-sm text-body capitalize">{{ inv.membership_role }} · expires {{ fmtDate(inv.expires_at) }}</p>
                    </div>
                    <div v-if="canManageMembers" class="flex gap-2">
                        <AppButton size="sm" variant="outline" @click="resend(inv)">Resend</AppButton>
                        <AppButton size="sm" variant="ghost" @click="revoke(inv)">Revoke</AppButton>
                    </div>
                </li>
            </ul>
        </AppCard>

        <AppCard>
            <template #header>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3>Roles</h3>
                    <AppButton v-if="canManageRoles" size="sm" @click="newRole">New custom role</AppButton>
                </div>
            </template>

            <form v-if="editingRole !== null" class="mb-6 rounded-2xl border border-line bg-surface p-4" @submit.prevent="saveRole">
                <AppInput v-model="roleForm.name" label="Role name" required :error="roleForm.errors.name" />
                <p v-if="roleForm.errors.permissions" class="mt-2 text-sm text-red-600">{{ roleForm.errors.permissions }}</p>
                <div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    <label v-for="(label, key) in permissionCatalogue" :key="key"
                        class="flex min-h-[40px] items-center gap-2 rounded-lg bg-white px-3 text-sm text-heading">
                        <input type="checkbox" class="h-4 w-4 text-primary"
                            :checked="roleForm.permissions.includes(key)" @change="togglePermission(key)">
                        {{ label }}
                    </label>
                </div>
                <div class="mt-4 flex gap-2">
                    <AppButton type="submit" :loading="roleForm.processing">Save role</AppButton>
                    <AppButton variant="ghost" @click="editingRole = null">Cancel</AppButton>
                </div>
            </form>

            <ul class="divide-y divide-line">
                <li v-for="role in roles" :key="role.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div>
                        <p class="text-sm font-semibold text-heading">
                            {{ role.name }}
                            <AppBadge v-if="role.is_system" variant="neutral" class="ml-2">System</AppBadge>
                        </p>
                        <p class="text-sm text-body">{{ (role.permissions ?? []).length }} permissions</p>
                    </div>
                    <div v-if="canManageRoles && role.slug !== 'owner'" class="flex gap-2">
                        <AppButton size="sm" variant="outline" @click="editRole(role)">Edit</AppButton>
                        <AppButton v-if="!role.is_system" size="sm" variant="ghost" @click="deleteRole(role)">Delete</AppButton>
                    </div>
                </li>
            </ul>
            <AppEmptyState v-if="!roles.length" title="No roles yet" description="System roles are created automatically for every institution." />
        </AppCard>
    </InstitutionLayout>
</template>
