<script setup>
import { computed, inject } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import InstitutionLayout from '@/Layouts/InstitutionLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';

defineProps({
    organizations: { type: Array, default: () => [] },
});

const route = inject('route');
const page = usePage();
const user = computed(() => page.props.auth?.user);
</script>

<template>
    <Head title="Institution dashboard" />

    <InstitutionLayout>
        <PageHeader icon="building"
            :title="`Welcome, ${user?.name ?? 'Institution'}`"
            subtitle="Your organizations on ParikshyaMantra — only ones you belong to are shown."
        >
            <template #actions>
                <AppButton :href="route('applications.institution.show')">Register another institution</AppButton>
            </template>
        </PageHeader>

        <AppEmptyState
            v-if="organizations.length === 0"
            title="No organizations yet"
            description="Register your institution or consultancy. Once approved, it will appear here with member management."
        >
            <template #action>
                <AppButton :href="route('applications.institution.show')">Register institution</AppButton>
            </template>
        </AppEmptyState>

        <div v-else class="grid gap-5 md:grid-cols-2">
            <AppCard v-for="org in organizations" :key="org.id">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3>{{ org.name }}</h3>
                        <p class="mt-1 text-sm capitalize">
                            {{ org.type }}<span v-if="org.district"> · {{ org.district }}</span>
                        </p>
                    </div>
                    <AppBadge :variant="org.status === 'active' ? 'success' : 'accent'" class="capitalize">
                        {{ org.status }}
                    </AppBadge>
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                    <div><dt class="font-medium">Your role</dt><dd class="capitalize text-heading">{{ org.membership_role }}</dd></div>
                    <div><dt class="font-medium">Members</dt><dd class="text-heading">{{ org.members_count }}</dd></div>
                </dl>
                <AppButton class="mt-5" :href="route('institution.org.dashboard', org.slug)">
                    Open institution portal
                </AppButton>
            </AppCard>
        </div>
    </InstitutionLayout>
</template>
