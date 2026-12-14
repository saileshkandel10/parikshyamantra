<script setup>
import { Head } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
defineProps({ certificates: Array });
const fmt = (d) => d ? new Date(d).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '';
</script>
<template>
    <Head title="Certificates" />
    <StudentLayout>
        <PageHeader title="Certificates" subtitle="Certificates issued to you, with public verification links." />
        <AppEmptyState v-if="!certificates.length" title="No certificates yet"
            description="Complete a certificate-enabled course to earn your first certificate." />
        <div v-else class="grid gap-4 md:grid-cols-2">
            <AppCard v-for="c in certificates" :key="c.id" class="border-2 !border-primary-light">
                <div class="flex flex-wrap gap-2">
                    <AppBadge v-if="c.status === 'issued'">Issued</AppBadge>
                    <AppBadge v-else variant="accent">Revoked</AppBadge>
                    <AppBadge variant="neutral">{{ c.certificate_number }}</AppBadge>
                </div>
                <h3 class="mt-3 text-lg">{{ c.title_en }}</h3>
                <p class="text-sm">{{ c.title_ne }}</p>
                <p class="mt-2 text-sm">
                    <span v-if="c.course">{{ c.course.title_en }} · </span>
                    <span v-if="c.test">{{ c.test.title_en }} · </span>
                    Issued {{ fmt(c.issued_at) }}
                </p>
                <AppButton class="mt-3" size="sm" variant="outline" :href="c.verify_url">Verify certificate</AppButton>
            </AppCard>
        </div>
    </StudentLayout>
</template>
