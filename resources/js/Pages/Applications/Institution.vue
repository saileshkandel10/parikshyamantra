<script setup>
import { computed, inject } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AccountLayout from '@/Layouts/AccountLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppAlert from '@/Components/AppAlert.vue';

const props = defineProps({
    application: { type: Object, default: null },
    organizations: { type: Array, default: () => [] },
});

const route = inject('route');

const form = useForm({
    organization_name: '',
    type: 'institution',
    registration_number: '',
    address: '',
    district: '',
    contact_email: '',
    contact_phone: '',
    website: '',
    description: '',
    document: null,
});

const canApply = computed(() => !props.application || props.application.status !== 'pending');

function onDocumentChange(event) {
    form.document = event.target.files[0] ?? null;
}

function submit() {
    form.post(route('applications.institution.store'), { forceFormData: true, preserveScroll: true });
}

function statusVariant(status) {
    return { pending: 'accent', approved: 'success', rejected: 'neutral' }[status] ?? 'primary';
}
</script>

<template>
    <Head title="Institution application" />

    <AccountLayout>
        <PageHeader
            title="Register your institution"
            subtitle="Bring your institution or consultancy to ParikshyaMantra with isolated data and your own members."
        />

        <AppCard v-if="organizations.length" class="mb-6">
            <template #header><h3>Your organizations</h3></template>
            <ul class="divide-y divide-line">
                <li v-for="org in organizations" :key="org.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div>
                        <p class="font-semibold text-heading">{{ org.name }}</p>
                        <p class="text-[13px] capitalize">{{ org.type }} · {{ org.membership_role }}</p>
                    </div>
                    <AppButton variant="outline" size="sm" :href="route('institution.organizations.show', org.id)">
                        Open
                    </AppButton>
                </li>
            </ul>
        </AppCard>

        <AppCard v-if="application" class="mb-6">
            <template #header>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3>Your latest application</h3>
                    <AppBadge :variant="statusVariant(application.status)" class="capitalize">
                        {{ application.status }}
                    </AppBadge>
                </div>
            </template>
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="font-medium">Organization</dt><dd class="text-heading">{{ application.organization_name }}</dd></div>
                <div><dt class="font-medium">Type</dt><dd class="capitalize text-heading">{{ application.type }}</dd></div>
                <div><dt class="font-medium">District</dt><dd class="text-heading">{{ application.district ?? '—' }}</dd></div>
                <div><dt class="font-medium">Contact email</dt><dd class="text-heading">{{ application.contact_email }}</dd></div>
            </dl>
            <AppAlert v-if="application.status === 'pending'" variant="info" class="mt-4">
                Your application is under review. We will notify you once a decision is made.
            </AppAlert>
            <AppAlert v-if="application.status === 'approved'" variant="success" class="mt-4">
                Approved — your organization is active.
                <Link :href="route('institution.dashboard')" class="font-semibold text-primary">Open institution dashboard →</Link>
            </AppAlert>
            <AppAlert v-if="application.status === 'rejected'" variant="warning" title="Application not approved" class="mt-4">
                {{ application.review_notes ?? 'You may submit a new application below.' }}
            </AppAlert>
        </AppCard>

        <AppCard v-if="canApply">
            <template #header><h3>Institution application form</h3></template>
            <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                <AppInput
                    v-model="form.organization_name"
                    label="Organization name"
                    required
                    :error="form.errors.organization_name"
                />
                <AppSelect
                    v-model="form.type"
                    label="Organization type"
                    required
                    :options="[
                        { value: 'institution', label: 'Educational institution' },
                        { value: 'consultancy', label: 'Consultancy' },
                    ]"
                    :error="form.errors.type"
                />
                <AppInput v-model="form.registration_number" label="Registration number" :error="form.errors.registration_number" />
                <AppInput v-model="form.district" label="District" placeholder="e.g. Kathmandu" :error="form.errors.district" />
                <AppInput v-model="form.address" label="Address" class="sm:col-span-2" :error="form.errors.address" />
                <AppInput v-model="form.contact_email" label="Contact email" type="email" required :error="form.errors.contact_email" />
                <AppInput v-model="form.contact_phone" label="Contact mobile" type="tel" placeholder="98XXXXXXXX" :error="form.errors.contact_phone" />
                <AppInput v-model="form.website" label="Website" type="url" placeholder="https://…" class="sm:col-span-2" :error="form.errors.website" />
                <AppTextarea
                    v-model="form.description"
                    label="About the organization"
                    class="sm:col-span-2"
                    :error="form.errors.description"
                />
                <div class="sm:col-span-2">
                    <label for="document" class="mb-1.5 block text-sm font-semibold text-heading">
                        Registration document (optional)
                    </label>
                    <input
                        id="document"
                        type="file"
                        accept=".pdf,.jpg,.jpeg,.png"
                        class="block w-full text-sm file:mr-3 file:min-h-[44px] file:rounded-xl file:border-0 file:bg-primary-light/50 file:px-4 file:font-semibold file:text-primary-dark"
                        @change="onDocumentChange"
                    />
                    <p class="mt-1.5 text-[13px]">PDF or image, max 5 MB. Stored privately and seen only by reviewers.</p>
                    <p v-if="form.errors.document" role="alert" class="mt-1 text-[13px] font-medium text-red-600">
                        {{ form.errors.document }}
                    </p>
                </div>
                <div class="sm:col-span-2">
                    <AppButton type="submit" size="lg" :loading="form.processing">Submit application</AppButton>
                </div>
            </form>
        </AppCard>
    </AccountLayout>
</template>
