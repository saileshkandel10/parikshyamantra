<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import Seo from '@/Components/Seo.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppAlert from '@/Components/AppAlert.vue';
defineProps({ material: Object, seo: Object });
const page = usePage();
</script>
<template>
    <Seo :seo="seo" />
    <PublicLayout>
        <section class="mx-auto w-full max-w-4xl px-4 py-12 sm:px-6 lg:px-8">
            <div class="flex flex-wrap gap-2">
                <AppBadge class="uppercase">{{ material.material_type }}</AppBadge>
                <AppBadge variant="neutral" class="capitalize">{{ material.access_level }}</AppBadge>
                <AppBadge v-if="material.resource_category">{{ material.resource_category.name_en }}</AppBadge>
            </div>
            <h1 class="mt-3">{{ material.title_en }}</h1>
            <p v-if="material.title_ne" class="mt-1 text-lg">{{ material.title_ne }}</p>
            <p v-if="material.description_en" class="mt-4 leading-relaxed">{{ material.description_en }}</p>
            <p v-if="material.description_ne" class="mt-3 leading-relaxed">{{ material.description_ne }}</p>
            <p class="mt-4 text-sm">{{ material.download_count }} downloads
                <span v-if="material.pages"> · {{ material.pages }} pages</span>
                <span v-if="material.price"> · NPR {{ material.price }}</span></p>
            <div v-if="material.can_download" class="mt-6 flex flex-wrap gap-3">
                <AppButton :href="`/resources/${material.id}/download`">Download</AppButton>
                <AppButton v-if="material.material_type === 'pdf'" :href="`/resources/${material.id}/view`" variant="outline">View PDF</AppButton>
                <a v-if="material.signed_download_url" :href="material.signed_download_url" class="inline-flex min-h-[44px] items-center text-sm font-semibold text-primary">Signed download link (15 min)</a>
            </div>
            <AppAlert v-else variant="info" class="mt-6" title="Access required">
                <span v-if="material.access_level === 'registered'">Please <Link href="/login" class="font-semibold text-primary">log in</Link> to download this resource.</span>
                <span v-else-if="material.access_level === 'enrolled'">Enroll in the linked course to download this resource.</span>
                <span v-else>This is paid material. <Link href="/packages" class="font-semibold text-primary">Browse packages</Link> or subscribe to unlock it.</span>
            </AppAlert>
        </section>
    </PublicLayout>
</template>
