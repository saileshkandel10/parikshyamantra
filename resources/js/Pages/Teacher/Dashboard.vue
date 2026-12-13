<script setup>
import { computed, inject } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';

defineProps({
    teacherProfile: { type: Object, default: null },
    organizations: { type: Array, default: () => [] },
});

const route = inject('route');
const page = usePage();
const user = computed(() => page.props.auth?.user);
</script>

<template>
    <Head title="Teacher dashboard" />

    <TeacherLayout>
        <PageHeader
            :title="`Welcome, ${user?.name ?? 'Teacher'}`"
            :subtitle="(user?.roles ?? []).join(', ')"
        />

        <div class="grid gap-5 lg:grid-cols-2">
            <AppCard>
                <template #header>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h3>Teacher profile</h3>
                        <AppBadge v-if="teacherProfile?.is_verified" variant="success">Verified teacher</AppBadge>
                    </div>
                </template>
                <dl v-if="teacherProfile" class="grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="font-medium">Type</dt><dd class="capitalize text-heading">{{ teacherProfile.type }} teacher</dd></div>
                    <div><dt class="font-medium">Qualification</dt><dd class="text-heading">{{ teacherProfile.qualification ?? '—' }}</dd></div>
                    <div><dt class="font-medium">Experience</dt><dd class="text-heading">{{ teacherProfile.experience_years ?? 0 }} years</dd></div>
                    <div><dt class="font-medium">Subjects</dt><dd class="text-heading">{{ teacherProfile.subjects ?? '—' }}</dd></div>
                </dl>
                <p v-else class="text-sm">
                    No teacher profile record yet. It is created when a teacher application is approved.
                </p>
                <AppButton variant="outline" size="sm" :href="route('profile.show')" class="mt-4">
                    Edit account profile
                </AppButton>
            </AppCard>

            <AppCard>
                <template #header><h3>Your organizations</h3></template>
                <p v-if="organizations.length === 0" class="text-sm">
                    You do not belong to any institution yet. Institutions can add you as a teacher member —
                    you will only ever see organizations you belong to.
                </p>
                <ul v-else class="space-y-2.5">
                    <li v-for="org in organizations" :key="org.id" class="flex flex-wrap items-center justify-between gap-3">
                        <span class="font-medium text-heading">{{ org.name }}</span>
                        <span class="flex items-center gap-2">
                            <AppBadge class="capitalize">{{ org.membership_role }}</AppBadge>
                            <AppButton variant="ghost" size="sm" :href="route('institution.organizations.show', org.id)">
                                Open →
                            </AppButton>
                        </span>
                    </li>
                </ul>
            </AppCard>
        </div>

        <AppEmptyState
            class="mt-6"
            title="Courses and examinations coming in later phases"
            description="Your verified teacher identity is ready. Course publishing, question banks and exam management will appear here as those modules are released."
        />
    </TeacherLayout>
</template>
