<script setup>
import { inject } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import InstitutionLayout from '@/Layouts/InstitutionLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
import AppBadge from '@/Components/AppBadge.vue';

const props = defineProps({
    organization: { type: Object, required: true },
    canManage: { type: Boolean, default: false },
});
const route = inject('route');
const o = props.organization;

const form = useForm({
    name: o.name ?? '', name_ne: o.name_ne ?? '', type: o.type ?? 'institution',
    description_en: o.description_en ?? '', description_ne: o.description_ne ?? '',
    registration_number: o.registration_number ?? '', pan_vat: o.pan_vat ?? '',
    address: o.address ?? '', district: o.district ?? '', province: o.province ?? '',
    email: o.email ?? '', phone: o.phone ?? '', website: o.website ?? '',
    established_year_bs: o.established_year_bs ?? '', is_public: !!o.is_public,
    logo: null, cover: null, _method: 'patch',
});

function submit() {
    form.post(route('institution.org.profile.update', o.slug), { forceFormData: true, preserveScroll: true });
}
</script>

<template>
    <Head :title="`${organization.name} profile`" />
    <InstitutionLayout>
        <PageHeader title="Institution profile" subtitle="Shown on your public profile when verified and public.">
            <template #actions>
                <AppBadge :variant="organization.verification_status === 'verified' ? 'success' : 'accent'">
                    {{ organization.verification_status }}
                </AppBadge>
                <AppButton v-if="organization.verification_status === 'verified' && organization.is_public"
                    variant="outline" :href="route('public.institutions.show', organization.slug)">
                    View public profile
                </AppButton>
            </template>
        </PageHeader>

        <AppCard>
            <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                <AppInput v-model="form.name" label="Name (English)" required :error="form.errors.name" :disabled="!canManage" />
                <AppInput v-model="form.name_ne" label="Name (Nepali)" :error="form.errors.name_ne" :disabled="!canManage" />
                <AppSelect v-model="form.type" label="Type" :disabled="!canManage"
                    :options="[{ value: 'institution', label: 'Institution' }, { value: 'consultancy', label: 'Consultancy' }, { value: 'school', label: 'School' }, { value: 'college', label: 'College' }, { value: 'training_center', label: 'Training center' }]" />
                <AppInput v-model="form.established_year_bs" label="Established year (BS)" type="number" :error="form.errors.established_year_bs" :disabled="!canManage" />
                <div class="sm:col-span-2"><AppTextarea v-model="form.description_en" label="Description (English)" :error="form.errors.description_en" :disabled="!canManage" /></div>
                <div class="sm:col-span-2"><AppTextarea v-model="form.description_ne" label="Description (Nepali)" :error="form.errors.description_ne" :disabled="!canManage" /></div>
                <AppInput v-model="form.registration_number" label="Registration number" :error="form.errors.registration_number" :disabled="!canManage" />
                <AppInput v-model="form.pan_vat" label="PAN / VAT" :error="form.errors.pan_vat" :disabled="!canManage" />
                <AppInput v-model="form.address" label="Address" :error="form.errors.address" :disabled="!canManage" />
                <AppInput v-model="form.district" label="District" :error="form.errors.district" :disabled="!canManage" />
                <AppInput v-model="form.province" label="Province" :error="form.errors.province" :disabled="!canManage" />
                <AppInput v-model="form.email" label="Email" type="email" :error="form.errors.email" :disabled="!canManage" />
                <AppInput v-model="form.phone" label="Phone" :error="form.errors.phone" :disabled="!canManage" />
                <AppInput v-model="form.website" label="Website" type="url" :error="form.errors.website" :disabled="!canManage" />
                <div>
                    <label class="mb-1 block text-sm font-semibold text-heading" for="logo">Logo</label>
                    <input id="logo" type="file" accept="image/*" class="w-full text-sm" :disabled="!canManage" @input="form.logo = $event.target.files[0]">
                    <p v-if="form.errors.logo" class="mt-1 text-sm text-red-600">{{ form.errors.logo }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-heading" for="cover">Cover image</label>
                    <input id="cover" type="file" accept="image/*" class="w-full text-sm" :disabled="!canManage" @input="form.cover = $event.target.files[0]">
                    <p v-if="form.errors.cover" class="mt-1 text-sm text-red-600">{{ form.errors.cover }}</p>
                </div>
                <label class="flex min-h-[44px] items-center gap-3 text-sm font-medium text-heading">
                    <input v-model="form.is_public" type="checkbox" class="h-5 w-5 rounded border-line text-primary" :disabled="!canManage">
                    Public profile visible (verified institutions only)
                </label>
                <div v-if="canManage" class="flex items-end">
                    <AppButton type="submit" :loading="form.processing">Save profile</AppButton>
                </div>
                <p v-else class="text-sm text-body sm:col-span-2">You can view this profile but not edit it. Ask an institution admin.</p>
            </form>
        </AppCard>
    </InstitutionLayout>
</template>
