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
    teacher_type: props.application.preferred_type,
    review_notes: '',
});

function submit() {
    form.post(route('admin.teacher-applications.review', props.application.id));
}

function statusVariant(value) {
    return { pending: 'accent', approved: 'success', rejected: 'neutral' }[value] ?? 'primary';
}
</script>

<template>
    <Head title="Review teacher application" />

    <AdminLayout>
        <PageHeader :title="application.applicant.name" :subtitle="application.applicant.email">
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
                    <div><dt class="font-medium">Preferred type</dt><dd class="capitalize text-heading">{{ application.preferred_type }} teacher</dd></div>
                    <div><dt class="font-medium">Experience</dt><dd class="text-heading">{{ application.experience_years }} years</dd></div>
                    <div><dt class="font-medium">Qualification</dt><dd class="text-heading">{{ application.qualification }}</dd></div>
                    <div><dt class="font-medium">Subjects</dt><dd class="text-heading">{{ application.subjects }}</dd></div>
                    <div><dt class="font-medium">Mobile</dt><dd class="text-heading">{{ application.applicant.phone ?? '—' }}</dd></div>
                    <div>
                        <dt class="font-medium">Supporting document</dt>
                        <dd class="text-heading">{{ application.has_document ? 'Uploaded (private storage)' : 'Not provided' }}</dd>
                    </div>
                </dl>
                <div v-if="application.bio" class="mt-5 border-t border-line pt-4">
                    <h4 class="mb-1.5">About the applicant</h4>
                    <p class="whitespace-pre-line text-sm">{{ application.bio }}</p>
                </div>
                <AppAlert v-if="application.status !== 'pending'" variant="info" class="mt-5">
                    Reviewed by {{ application.reviewer?.name ?? '—' }}.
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
                        :error="form.errors.decision"
                    />
                    <AppSelect
                        v-if="form.decision === 'approved'"
                        v-model="form.teacher_type"
                        label="Grant teacher type"
                        required
                        :options="[
                            { value: 'external', label: 'External Teacher' },
                            { value: 'internal', label: 'Internal Teacher' },
                            { value: 'guest', label: 'Guest Teacher' },
                            { value: 'assistant', label: 'Assistant Teacher' },
                        ]"
                        hint="Approval assigns the teacher role and creates a verified teacher profile."
                        :error="form.errors.teacher_type"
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
            <Link :href="route('admin.teacher-applications.index')" class="font-semibold text-primary">
                ← Back to teacher applications
            </Link>
        </p>
    </AdminLayout>
</template>
