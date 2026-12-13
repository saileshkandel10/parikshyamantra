<script setup>
import { inject } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppAlert from '@/Components/AppAlert.vue';

const props = defineProps({
    application: { type: Object, required: true },
});

const route = inject('route');

const form = useForm({
    decision: 'approved',
    review_notes: '',
});

function submit() {
    form.post(route('admin.institution-applications.review', props.application.id));
}

function statusVariant(value) {
    return { pending: 'accent', approved: 'success', rejected: 'neutral' }[value] ?? 'primary';
}
</script>

<template>
    <Head title="Review institution application" />

    <AdminLayout>
        <PageHeader :title="application.organization_name" :subtitle="`Applied by ${application.applicant.name} · ${application.applicant.email}`">
            <template #actions>
                <AppBadge :variant="statusVariant(application.status)" class="capitalize">
                    {{ application.status }}
                </AppBadge>
            </template>
        </PageHeader>

        <div class="grid gap-6 lg:grid-cols-2">
            <AppCard>
                <template #header><h3>Application details</h3></template>
                <dl class="grid gap-3.5 text-sm sm:grid-cols-2">
                    <div><dt class="font-medium">Type</dt><dd class="capitalize text-heading">{{ application.type }}</dd></div>
                    <div><dt class="font-medium">Registration no.</dt><dd class="text-heading">{{ application.registration_number ?? '—' }}</dd></div>
                    <div><dt class="font-medium">District</dt><dd class="text-heading">{{ application.district ?? '—' }}</dd></div>
                    <div><dt class="font-medium">Address</dt><dd class="text-heading">{{ application.address ?? '—' }}</dd></div>
                    <div><dt class="font-medium">Contact email</dt><dd class="text-heading">{{ application.contact_email }}</dd></div>
                    <div><dt class="font-medium">Contact mobile</dt><dd class="text-heading">{{ application.contact_phone ?? '—' }}</dd></div>
                    <div><dt class="font-medium">Website</dt><dd class="break-all text-heading">{{ application.website ?? '—' }}</dd></div>
                    <div>
                        <dt class="font-medium">Registration document</dt>
                        <dd class="text-heading">{{ application.has_document ? 'Uploaded (private storage)' : 'Not provided' }}</dd>
                    </div>
                </dl>
                <div v-if="application.description" class="mt-5 border-t border-line pt-4">
                    <h4 class="mb-1.5">About the organization</h4>
                    <p class="whitespace-pre-line text-sm">{{ application.description }}</p>
                </div>
                <AppAlert v-if="application.status !== 'pending'" variant="info" class="mt-5">
                    Reviewed by {{ application.reviewer?.name ?? '—' }}.
                    <span v-if="application.organization">Organization: {{ application.organization.name }}.</span>
                    <span v-if="application.review_notes">{{ application.review_notes }}</span>
                </AppAlert>
            </AppCard>

            <AppCard v-if="application.status === 'pending'">
                <template #header><h3>Decision</h3></template>
                <form class="space-y-4" @submit.prevent="submit">
                    <AppSelect
                        v-model="form.decision"
                        label="Decision"
                        required
                        :options="[
                            { value: 'approved', label: 'Approve' },
                            { value: 'rejected', label: 'Reject' },
                        ]"
                        hint="Approval creates the organization and makes the applicant its owner."
                        :error="form.errors.decision"
                    />
                    <AppTextarea
                        v-model="form.review_notes"
                        label="Review notes"
                        :required="form.decision === 'rejected'"
                        :hint="form.decision === 'rejected' ? 'Required — shown to the applicant.' : 'Optional — shown to the applicant.'"
                        :error="form.errors.review_notes"
                    />
                    <AppButton type="submit" size="lg" :loading="form.processing">
                        {{ form.decision === 'approved' ? 'Approve application' : 'Reject application' }}
                    </AppButton>
                </form>
            </AppCard>
        </div>

        <p class="mt-6 text-sm">
            <Link :href="route('admin.institution-applications.index')" class="font-semibold text-primary">
                ← Back to institution applications
            </Link>
        </p>
    </AdminLayout>
</template>
