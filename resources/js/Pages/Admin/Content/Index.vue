<script setup>
import { inject, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
const props = defineProps({ type: String, label: String, workflow: Boolean, items: Object,
    filters: Object, canCreate: Boolean, canReview: Boolean, canPublish: Boolean });
const route = inject('route');
const search = ref(props.filters?.search || ''); const status = ref(props.filters?.status || '');
function apply() { router.get(route('admin.content.index', props.type),
    { search: search.value || undefined, status: status.value || undefined }, { preserveState: true, replace: true }); }
function transition(item, action) {
    let comment = null;
    if (['reject', 'correction'].includes(action)) {
        comment = prompt(`Review comment for "${item.title_en}" (required):`);
        if (!comment) return;
    } else if (!confirm(`${action.replace('_', ' ')} "${item.title_en}"?`)) return;
    router.post(route('admin.content.transition', [props.type, item.id]), { action, comment }, { preserveScroll: true });
}
function destroy(item) {
    if (confirm(`Delete "${item.title_en}"?`))
        router.delete(route('admin.content.destroy', [props.type, item.id]), { preserveScroll: true });
}
const actionsFor = (item) => {
    if (!props.workflow) return [];
    const map = { draft: ['submit', 'archive'], correction: ['submit'], rejected: ['submit', 'archive'],
        submitted: ['start_review', 'approve', 'correction', 'reject'],
        under_review: ['approve', 'correction', 'reject'], approved: ['publish', 'archive'],
        published: ['unpublish', 'archive'], archived: ['restore'] };
    return map[item.status] || [];
};
</script>
<template>
    <Head :title="label" />
    <AdminLayout>
        <PageHeader :title="label" subtitle="Content workflow: draft → submitted → review → approved → published.">
            <template #actions>
                <AppButton v-if="canCreate" :href="route('admin.content.create', type)">New {{ label.slice(0, -1) }}</AppButton>
            </template>
        </PageHeader>
        <form class="mb-5 flex flex-wrap gap-3" @submit.prevent="apply">
            <input v-model="search" type="search" placeholder="Search title…" aria-label="Search"
                class="min-h-[44px] flex-1 rounded-xl border border-line px-4 text-[15px] sm:max-w-xs" />
            <select v-model="status" aria-label="Status" class="min-h-[44px] rounded-xl border border-line px-3 text-[15px]" @change="apply">
                <option value="">All statuses</option>
                <option v-for="s in ['draft','submitted','under_review','approved','published','rejected','correction','archived']" :key="s" :value="s">{{ s.replace('_', ' ') }}</option>
            </select>
            <button type="submit" class="min-h-[44px] rounded-xl bg-primary px-5 font-semibold text-white">Filter</button>
        </form>
        <AppEmptyState v-if="!items.data.length" :title="`No ${label.toLowerCase()} yet`" description="Create the first item to get started." />
        <div v-else class="space-y-3">
            <AppCard v-for="item in items.data" :key="item.id">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap gap-2">
                            <AppBadge class="capitalize">{{ item.status.replace('_', ' ') }}</AppBadge>
                            <AppBadge v-if="item.type" variant="neutral" class="capitalize">{{ item.type.replace('_', ' ') }}</AppBadge>
                            <AppBadge v-if="item.audience" variant="neutral" class="capitalize">{{ item.audience }}</AppBadge>
                            <AppBadge v-if="item.access_level" variant="neutral" class="capitalize">{{ item.access_level }}</AppBadge>
                        </div>
                        <h3 class="mt-1.5">{{ item.title_en }}</h3>
                        <p class="text-[13px]"><span v-if="item.slug">/{{ item.slug }} · </span>
                            <span v-if="item.author_name">by {{ item.author_name }} · </span>
                            <span v-if="item.publish_at">publish {{ new Date(item.publish_at).toLocaleString('en-GB') }}</span></p>
                        <p v-if="item.review_comment" class="mt-1 text-[13px] italic">Review: {{ item.review_comment }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <AppButton size="sm" variant="outline" :href="route('admin.content.edit', [type, item.id])">Edit</AppButton>
                        <AppButton v-if="workflow" size="sm" variant="ghost" :href="route('admin.content.preview', [type, item.id])">Preview</AppButton>
                        <AppButton v-for="a in actionsFor(item)" :key="a" size="sm"
                            :variant="a === 'publish' || a === 'approve' ? 'primary' : 'outline'"
                            class="capitalize" @click="transition(item, a)">{{ a.replace('_', ' ') }}</AppButton>
                        <AppButton size="sm" variant="ghost" @click="destroy(item)">Delete</AppButton>
                    </div>
                </div>
            </AppCard>
        </div>
        <AppPagination :links="items.links" class="mt-5" />
    </AdminLayout>
</template>
