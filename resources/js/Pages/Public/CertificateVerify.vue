<script setup>
import { Head, Link } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
defineProps({ certificate: Object });
</script>
<template>
    <Head title="Verify certificate" />
    <PublicLayout>
        <div class="mx-auto max-w-2xl px-4 py-10">
            <h1 class="text-center">Certificate verification</h1>
            <AppEmptyState v-if="!certificate" class="mt-6" title="Certificate not found"
                description="This verification code does not match any certificate issued by ParikshyaMantra." />
            <AppCard v-else class="mt-6 border-2 !border-primary-light text-center">
                <AppBadge v-if="certificate.valid">Valid certificate</AppBadge>
                <AppBadge v-else variant="accent">Revoked — not valid</AppBadge>
                <h2 class="mt-4 text-2xl">{{ certificate.title_en }}</h2>
                <p class="text-sm">{{ certificate.title_ne }}</p>
                <p class="mt-5 text-sm">Awarded to</p>
                <p class="text-xl font-bold text-heading">{{ certificate.holder }}</p>
                <dl class="mx-auto mt-5 grid max-w-md gap-2 text-left text-sm">
                    <div class="flex justify-between gap-3"><dt>Certificate number</dt><dd class="font-semibold text-heading">{{ certificate.certificate_number }}</dd></div>
                    <div class="flex justify-between gap-3"><dt>Issued</dt><dd class="font-semibold text-heading">{{ certificate.issued_at }}</dd></div>
                    <div v-if="certificate.course" class="flex justify-between gap-3"><dt>Course</dt><dd class="font-semibold text-heading">{{ certificate.course }}</dd></div>
                    <div v-if="certificate.test" class="flex justify-between gap-3"><dt>Test</dt><dd class="font-semibold text-heading">{{ certificate.test }}</dd></div>
                    <div class="flex justify-between gap-3"><dt>Status</dt><dd class="font-semibold capitalize text-heading">{{ certificate.status }}</dd></div>
                </dl>
            </AppCard>
            <p class="mt-6 text-center text-sm"><Link href="/" class="font-semibold text-primary">← ParikshyaMantra home</Link></p>
        </div>
    </PublicLayout>
</template>
