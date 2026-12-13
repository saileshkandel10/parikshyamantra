<script setup>
import { computed, inject } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppAlert from '@/Components/AppAlert.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppBadge from '@/Components/AppBadge.vue';

defineProps({
    organizations: { type: Array, default: () => [] },
    phoneVerified: { type: Boolean, default: false },
    hasPhone: { type: Boolean, default: false },
});

const route = inject('route');
const page = usePage();
const user = computed(() => page.props.auth?.user);
</script>

<template>
    <Head title="Student dashboard" />

    <StudentLayout>
        <PageHeader
            :title="`Welcome, ${user?.name ?? 'Student'}`"
            subtitle="Your preparation home on ParikshyaMantra."
        />

        <AppAlert v-if="hasPhone && !phoneVerified" variant="warning" title="Verify your mobile number" class="mb-6">
            Verified contact details help institutions and teachers reach you.
            <a :href="route('mobile.verification.show')" class="font-semibold text-primary">Verify now →</a>
        </AppAlert>

        <AppEmptyState
            title="No examinations or courses yet"
            description="Enrolled courses, scheduled mock exams and results will appear here as those modules are released. Your account and roles are ready."
        />

        <div class="mt-6 grid gap-5 md:grid-cols-2">
            <AppCard>
                <h3>Your organizations</h3>
                <p v-if="organizations.length === 0" class="mt-2 text-sm">
                    You are not a member of any institution yet. When an institution adds you, it will appear here.
                </p>
                <ul v-else class="mt-3 space-y-2.5">
                    <li v-for="org in organizations" :key="org.id" class="flex items-center justify-between gap-3">
                        <span class="font-medium text-heading">{{ org.name }}</span>
                        <AppBadge class="capitalize">{{ org.membership_role }}</AppBadge>
                    </li>
                </ul>
            </AppCard>

            <AppCard>
                <h3>Grow with ParikshyaMantra</h3>
                <p class="mt-2 text-sm">
                    Teachers and institutions join through reviewed applications — your student account stays as it is.
                </p>
                <div class="mt-4 flex flex-wrap gap-3">
                    <AppButton variant="outline" :href="route('applications.teacher.show')">Become a teacher</AppButton>
                    <AppButton variant="outline" :href="route('applications.institution.show')">Register institution</AppButton>
                </div>
            </AppCard>
        </div>
    </StudentLayout>
</template>
