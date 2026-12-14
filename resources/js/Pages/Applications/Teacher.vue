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
    isTeacher: { type: Boolean, default: false },
    teacherProfile: { type: Object, default: null },
});

const route = inject('route');

const form = useForm({
    preferred_type: 'external',
    qualification: '',
    experience_years: 0,
    subjects: '',
    bio: '',
    document: null,
});

const canApply = computed(() => !props.application || props.application.status === 'rejected');

function onDocumentChange(event) {
    form.document = event.target.files[0] ?? null;
}

function submit() {
    form.post(route('applications.teacher.store'), { forceFormData: true, preserveScroll: true });
}

function statusVariant(status) {
    return { pending: 'accent', approved: 'success', rejected: 'neutral' }[status] ?? 'primary';
}
</script>

<template>
    <Head title="Teacher application" />

    <AccountLayout>
        <PageHeader
            title="Become a teacher"
            subtitle="Apply to teach on ParikshyaMantra as an internal or external verified teacher."
        />

        <AppAlert v-if="isTeacher" variant="success" title="You are a verified teacher" class="mb-6">
            <span v-if="teacherProfile">
                {{ (teacherProfile.teacher_type ?? teacherProfile.type).replaceAll('_',' ') }} teacher ·
                {{ teacherProfile.qualification }} · {{ teacherProfile.subjects }}
            </span>
            <Link :href="route('teacher.dashboard')" class="ml-2 font-semibold text-primary">Open teacher dashboard →</Link>
        </AppAlert>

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
                <div><dt class="font-medium">Preferred type</dt><dd class="capitalize text-heading">{{ application.preferred_type }}</dd></div>
                <div><dt class="font-medium">Qualification</dt><dd class="text-heading">{{ application.qualification }}</dd></div>
                <div><dt class="font-medium">Experience</dt><dd class="text-heading">{{ application.experience_years }} years</dd></div>
                <div><dt class="font-medium">Subjects</dt><dd class="text-heading">{{ application.subjects }}</dd></div>
            </dl>
            <AppAlert v-if="application.status === 'pending'" variant="info" class="mt-4">
                Your application is under review. We will notify you once a decision is made.
            </AppAlert>
            <AppAlert v-if="application.status === 'rejected'" variant="warning" title="Application not approved" class="mt-4">
                {{ application.review_notes ?? 'You may submit a new application below.' }}
            </AppAlert>
        </AppCard>

        <AppCard v-if="canApply && !isTeacher">
            <template #header><h3>Teacher application form</h3></template>
            <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                <AppSelect
                    v-model="form.preferred_type"
                    label="Teacher type"
                    required
                    :options="[
                        { value: 'external', label: 'External teacher (marketplace)' },
                        { value: 'internal', label: 'Internal teacher (platform team)' },
                        { value: 'guest', label: 'Guest teacher' },
                        { value: 'assistant', label: 'Assistant teacher' },
                    ]"
                    :error="form.errors.preferred_type"
                />
                <AppInput
                    v-model="form.experience_years"
                    label="Years of experience"
                    type="number"
                    required
                    :error="form.errors.experience_years"
                />
                <AppInput
                    v-model="form.qualification"
                    label="Highest qualification"
                    placeholder="e.g. M.Ed, MSc Mathematics"
                    required
                    :error="form.errors.qualification"
                />
                <AppInput
                    v-model="form.subjects"
                    label="Subjects you teach"
                    placeholder="e.g. Mathematics, Loksewa GK"
                    required
                    :error="form.errors.subjects"
                />
                <AppTextarea
                    v-model="form.bio"
                    label="About you"
                    class="sm:col-span-2"
                    placeholder="Teaching background, institutions, results…"
                    :error="form.errors.bio"
                />
                <div class="sm:col-span-2">
                    <label for="document" class="mb-1.5 block text-sm font-semibold text-heading">
                        Supporting document (optional)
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
