<script setup>
import { computed, inject, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import InstitutionLayout from '@/Layouts/InstitutionLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppAlert from '@/Components/AppAlert.vue';

const props = defineProps({
    organization: { type: Object, required: true },
    members: { type: Array, default: () => [] },
    actorMembershipRole: { type: String, default: null },
    canManageMembers: { type: Boolean, default: false },
});

const route = inject('route');
const page = usePage();
const currentUserId = computed(() => page.props.auth?.user?.id);

const membershipOptions = computed(() => {
    const all = [
        { value: 'owner', label: 'Owner' },
        { value: 'admin', label: 'Admin' },
        { value: 'staff', label: 'Staff' },
        { value: 'teacher', label: 'Teacher' },
        { value: 'student', label: 'Student' },
    ];
    // Organization admins may only grant staff/teacher/student memberships.
    return props.actorMembershipRole === 'admin'
        ? all.filter((option) => ['staff', 'teacher', 'student'].includes(option.value))
        : all;
});

const addForm = useForm({ email: '', membership_role: 'staff' });
const editingMember = ref(null);
const editRole = ref('staff');

function submitAdd() {
    addForm.post(route('institution.organizations.members.store', props.organization.id), {
        preserveScroll: true,
        onSuccess: () => addForm.reset('email'),
    });
}

function startEdit(member) {
    editingMember.value = member.id;
    editRole.value = member.membership_role;
}

function submitEdit(member) {
    router.patch(
        route('institution.organizations.members.update', [props.organization.id, member.id]),
        { membership_role: editRole.value },
        { preserveScroll: true, onSuccess: () => { editingMember.value = null; } },
    );
}

function removeMember(member) {
    if (window.confirm(`Remove ${member.name} from ${props.organization.name}?`)) {
        router.delete(
            route('institution.organizations.members.destroy', [props.organization.id, member.id]),
            { preserveScroll: true },
        );
    }
}

function canManageMember(member) {
    if (!props.canManageMembers || member.is_owner || member.id === currentUserId.value) {
        return false;
    }
    if (props.actorMembershipRole === 'admin' && ['owner', 'admin'].includes(member.membership_role)) {
        return false;
    }
    return true;
}
</script>

<template>
    <Head :title="organization.name" />

    <InstitutionLayout>
        <PageHeader :title="organization.name" :subtitle="`${organization.type} · /${organization.slug}`">
            <template #actions>
                <AppBadge :variant="organization.status === 'active' ? 'success' : 'accent'" class="capitalize">
                    {{ organization.status }}
                </AppBadge>
                <AppBadge v-if="actorMembershipRole" class="capitalize">
                    You: {{ actorMembershipRole }}
                </AppBadge>
            </template>
        </PageHeader>

        <div class="grid gap-6 lg:grid-cols-[1fr_1.4fr]">
            <AppCard>
                <template #header><h3>Organization details</h3></template>
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="font-medium">Owner</dt><dd class="text-right text-heading">{{ organization.owner?.name ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="font-medium">Registration no.</dt><dd class="text-right text-heading">{{ organization.registration_number ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="font-medium">District</dt><dd class="text-right text-heading">{{ organization.district ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="font-medium">Address</dt><dd class="text-right text-heading">{{ organization.address ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="font-medium">Email</dt><dd class="break-all text-right text-heading">{{ organization.email ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="font-medium">Phone</dt><dd class="text-right text-heading">{{ organization.phone ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="font-medium">Website</dt><dd class="break-all text-right text-heading">{{ organization.website ?? '—' }}</dd></div>
                </dl>
                <p v-if="organization.description" class="mt-5 whitespace-pre-line border-t border-line pt-4 text-sm">
                    {{ organization.description }}
                </p>
            </AppCard>

            <div class="space-y-6">
                <AppCard :padded="false">
                    <template #header><h3>Members ({{ members.length }})</h3></template>
                    <ul class="divide-y divide-line">
                        <li v-for="member in members" :key="member.id" class="px-5 py-3.5 sm:px-6">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate font-semibold text-heading">
                                        {{ member.name }}
                                        <span v-if="member.id === currentUserId" class="text-[13px] font-medium text-body">(you)</span>
                                    </p>
                                    <p class="truncate text-[13px]">{{ member.email }}</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <AppBadge class="capitalize">{{ member.membership_role }}</AppBadge>
                                    <AppBadge v-if="member.membership_status !== 'active'" variant="accent" class="capitalize">
                                        {{ member.membership_status }}
                                    </AppBadge>
                                    <template v-if="canManageMember(member)">
                                        <AppButton variant="ghost" size="sm" @click="startEdit(member)">Change role</AppButton>
                                        <AppButton variant="ghost" size="sm" @click="removeMember(member)">Remove</AppButton>
                                    </template>
                                </div>
                            </div>
                            <form
                                v-if="editingMember === member.id"
                                class="mt-3 flex flex-wrap items-end gap-3"
                                @submit.prevent="submitEdit(member)"
                            >
                                <AppSelect
                                    v-model="editRole"
                                    label="Membership role"
                                    class="w-48"
                                    :options="membershipOptions"
                                />
                                <AppButton type="submit" size="sm">Save</AppButton>
                                <AppButton variant="outline" size="sm" @click="editingMember = null">Cancel</AppButton>
                            </form>
                        </li>
                    </ul>
                </AppCard>

                <AppCard v-if="canManageMembers">
                    <template #header><h3>Add member</h3></template>
                    <p class="mb-4 text-sm">
                        The person must already have a ParikshyaMantra account. They will only gain access to
                        this organization.
                    </p>
                    <form class="grid gap-4 sm:grid-cols-[1fr_180px_auto] sm:items-end" @submit.prevent="submitAdd">
                        <AppInput
                            v-model="addForm.email"
                            label="Member email"
                            type="email"
                            required
                            :error="addForm.errors.email"
                        />
                        <AppSelect
                            v-model="addForm.membership_role"
                            label="Membership role"
                            required
                            :options="membershipOptions"
                            :error="addForm.errors.membership_role"
                        />
                        <AppButton type="submit" :loading="addForm.processing">Add member</AppButton>
                    </form>
                </AppCard>

                <AppAlert v-else variant="info">
                    Only this organization's owner or admins can manage members.
                </AppAlert>
            </div>
        </div>

        <p class="mt-6 text-sm">
            <Link :href="route('institution.dashboard')" class="font-semibold text-primary">
                ← Back to institution dashboard
            </Link>
        </p>
    </InstitutionLayout>
</template>
