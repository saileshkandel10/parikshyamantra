<script setup>
import { inject } from 'vue';
import { Head } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
defineProps({ type: String, label: String, item: Object });
const route = inject('route');
</script>
<template>
    <Head :title="`Preview — ${item.title_en}`" />
    <AdminLayout>
        <PageHeader :title="item.title_en" :subtitle="`Preview · status: ${item.status}`">
            <template #actions><AppButton variant="outline" :href="route('admin.content.edit', [type, item.id])">Edit</AppButton></template>
        </PageHeader>
        <AppCard>
            <div class="flex flex-wrap gap-2"><AppBadge class="capitalize">{{ item.status.replace('_', ' ') }}</AppBadge></div>
            <p v-if="item.title_ne" class="mt-2 text-lg">{{ item.title_ne }}</p>
            <div v-if="item.body_en" class="mt-4 space-y-4 leading-relaxed" v-html="item.body_en" />
            <p v-else-if="item.description_en" class="mt-4">{{ item.description_en }}</p>
            <div v-if="item.body_ne" class="mt-6 space-y-4 border-t border-line pt-4 leading-relaxed" v-html="item.body_ne" />
        </AppCard>
    </AdminLayout>
</template>
