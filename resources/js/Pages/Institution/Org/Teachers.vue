<script setup>
import { inject } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import InstitutionLayout from '@/Layouts/InstitutionLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';

const props = defineProps({
    organization: { type: Object, required: true },
    teachers: { type: Array, default: () => [] },
    groups: { type: Array, default: () => [] },
    limits: { type: Object, default: null },
    canAssign: { type: Boolean, default: false },
});
const route = inject('route');
const slug = props.organization.slug;

const form = useForm({ email: '' });
function addTeacher() {
    form.post(route('institution.org.teachers.store', slug),
        { preserveScroll: true, onSuccess: () => form.reset() });
}
function removeTeacher(t) {
    if (confirm(`Remove ${t.name} from this institution? Group assignments will be removed too.`)) {
        router.delete(route('institution.org.teachers.destroy', [slug, t.id]), { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="`${organization.name} teachers`" />
    <InstitutionLayout>
        <PageHeader title="Teachers"
            :subtitle="limits ? `${limits.teachers_used} teachers${limits.teacher_limit ? ` of ${limits.teacher_limit} on the ${limits.plan?.name_en ?? ''} plan` : ''}` : ''" />

        <AppCard v-if="canAssign" class="mb-6">
            <template #header><h3>Add verified teacher</h3></template>
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="addTeacher">
                <AppInput v-model="form.email" label="Teacher email" type="email" required :error="form.errors.email" />
                <AppButton type="submit" :loading="form.processing">Add teacher</AppButton>
                <Link :href="route('institution.org.members', slug)" class="inline-flex min-h-[44px] items-center text-sm font-semibold text-primary">
                    Or invite by email
                </Link>
            </form>
            <p class="mt-3 text-sm text-body">Only verified teachers can be added. Assign them to groups from each group page — multiple teachers per group and course are supported.</p>
        </AppCard>

        <div v-if="teachers.length" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <AppCard v-for="t in teachers" :key="t.id">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3>{{ t.name }}</h3>
                        <p class="text-sm text-body">{{ t.email }}</p>
                    </div>
                    <AppBadge :variant="t.verified ? 'success' : 'accent'">{{ t.verified ? 'Verified' : 'Unverified' }}</AppBadge>
                </div>
                <p v-if="t.teacher_type" class="mt-2 text-sm capitalize text-body">{{ t.teacher_type.replace('_', ' ') }} teacher</p>
                <div class="mt-3">
                    <p class="text-sm font-semibold text-heading">Groups</p>
                    <p v-if="t.groups.length" class="mt-1 flex flex-wrap gap-1">
                        <AppBadge v-for="g in t.groups" :key="g.id" variant="neutral">
                            {{ g.name_en }}<span v-if="g.is_lead"> · Lead</span>
                        </AppBadge>
                    </p>
                    <p v-else class="text-sm text-body">Not assigned to a group yet.</p>
                </div>
                <div class="mt-3">
                    <p class="text-sm font-semibold text-heading">Institution courses</p>
                    <p v-if="t.courses.length" class="mt-1 text-sm text-body">{{ t.courses.map((c) => c.title_en).join(', ') }}</p>
                    <p v-else class="text-sm text-body">No institution courses yet.</p>
                </div>
                <button v-if="canAssign" type="button" class="mt-4 min-h-[40px] text-sm font-semibold text-red-600" @click="removeTeacher(t)">
                    Remove from institution
                </button>
            </AppCard>
        </div>
        <AppEmptyState v-else title="No teachers yet" description="Add a verified teacher by email, or invite one from Members & roles." />
    </InstitutionLayout>
</template>
