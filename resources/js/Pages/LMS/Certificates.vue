<script setup>
import { inject } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
defineProps({ certificates: Object, courses: Array, tests: Array });
const route = inject('route');
const form = useForm({ email: '', title_en: '', title_ne: '', course_id: '', exam_test_id: '' });
function submit() { form.post(route('admin.certificates.store'), { preserveScroll: true, onSuccess: () => form.reset() }); }
function revoke(c) {
    if (confirm(`Revoke certificate ${c.certificate_number}?`))
        router.post(route('admin.certificates.revoke', c.id), {}, { preserveScroll: true });
}
const fmt = (d) => d ? new Date(d).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '';
</script>
<template>
    <Head title="Certificates" />
    <AdminLayout>
        <PageHeader title="Certificates" subtitle="Issue and revoke student certificates. Each has a public verification code." />
        <div class="grid gap-5 lg:grid-cols-[1fr_360px]">
            <div>
                <AppEmptyState v-if="!certificates.data.length" title="No certificates yet"
                    description="Certificates are issued automatically on certificate-enabled course completion, or manually here." />
                <div v-else class="grid gap-4 md:grid-cols-2">
                    <AppCard v-for="c in certificates.data" :key="c.id">
                        <div class="flex flex-wrap gap-2">
                            <AppBadge v-if="c.status === 'issued'">Issued</AppBadge>
                            <AppBadge v-else variant="accent">Revoked</AppBadge>
                            <AppBadge variant="neutral">{{ c.certificate_number }}</AppBadge>
                        </div>
                        <h3 class="mt-2 text-lg">{{ c.title_en }}</h3>
                        <p class="text-sm">{{ c.user?.name }} · {{ c.user?.email }}</p>
                        <p class="mt-1 text-[13px]">{{ fmt(c.issued_at) }}<span v-if="c.course"> · {{ c.course.title_en }}</span></p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <AppButton size="sm" variant="outline" :href="route('certificates.verify', c.verification_code)">Verify page</AppButton>
                            <AppButton v-if="c.status === 'issued'" size="sm" variant="ghost" @click="revoke(c)">Revoke</AppButton>
                        </div>
                    </AppCard>
                </div>
                <AppPagination :links="certificates.links" class="mt-5" />
            </div>
            <AppCard class="h-fit">
                <h2 class="mb-4 text-lg">Issue certificate</h2>
                <form class="space-y-4" @submit.prevent="submit">
                    <AppInput v-model="form.email" type="email" label="Student email" required :error="form.errors.email" />
                    <AppInput v-model="form.title_en" label="Title (English)" required :error="form.errors.title_en" />
                    <AppInput v-model="form.title_ne" label="Title (Nepali)" required :error="form.errors.title_ne" />
                    <AppSelect v-model="form.course_id" label="Course (optional)"
                        :options="[{ value: '', label: 'None' }, ...courses.map(c => ({ value: c.id, label: c.title_en }))]" />
                    <AppSelect v-model="form.exam_test_id" label="Test (optional)"
                        :options="[{ value: '', label: 'None' }, ...tests.map(t => ({ value: t.id, label: t.title_en }))]" />
                    <AppButton type="submit" :loading="form.processing" class="w-full">Issue certificate</AppButton>
                </form>
            </AppCard>
        </div>
    </AdminLayout>
</template>
