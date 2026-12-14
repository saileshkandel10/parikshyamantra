<script setup>
import { inject, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
const props = defineProps({ notifications: Object, unreadCount: Number, filters: Object, categories: { type: Array, default: () => [] } });
const route = inject('route');
const fmt = (d) => d ? new Date(d).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '';
function markRead(n) { router.post(route('student.notifications.read', n.id), {}, { preserveScroll: true }); }
const category = ref(props.filters?.category || '');
function applyFilter() { router.get(route('student.notifications'), { category: category.value || undefined }, { preserveState: true, replace: true }); }
function markAll() { router.post(route('student.notifications.read-all'), {}, { preserveScroll: true }); }
</script>
<template>
    <Head title="Notifications" />
    <StudentLayout>
        <PageHeader title="Notifications" :subtitle="unreadCount ? `${unreadCount} unread` : 'You are all caught up.'">
            <template #actions>
                <select v-model="category" aria-label="Category" class="min-h-[44px] rounded-xl border border-line px-3 capitalize" @change="applyFilter">
                        <option value="">All categories</option>
                        <option v-for="c in categories" :key="c" :value="c">{{ c }}</option>
                    </select>
                    <AppButton v-if="unreadCount" variant="outline" @click="markAll">Mark all read</AppButton>
            </template>
        </PageHeader>
        <AppEmptyState v-if="!notifications.data.length" title="No notifications"
            description="Result releases, new goal-matched tests and certificates will notify you here." />
        <AppCard v-else class="!p-0 overflow-hidden">
            <ul class="divide-y divide-line">
                <li v-for="n in notifications.data" :key="n.id" class="px-4 py-3" :class="n.read_at ? '' : 'bg-primary-light/25'">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="font-semibold text-heading">{{ n.data?.title }}</p>
                        <AppBadge v-if="n.data?.category" variant="neutral" class="capitalize">{{ n.data.category }}</AppBadge>
                        <AppBadge v-if="!n.read_at" variant="accent">New</AppBadge>
                    </div>
                    <p class="mt-0.5 text-sm">{{ n.data?.message }}</p>
                    <p class="mt-0.5 text-[12px]">{{ fmt(n.created_at) }}</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <Link v-if="n.data?.url" :href="n.data.url" class="text-sm font-semibold text-primary">Open →</Link>
                        <button v-if="!n.read_at" type="button" class="text-sm font-semibold text-primary" @click="markRead(n)">Mark read</button>
                    </div>
                </li>
            </ul>
        </AppCard>
        <AppPagination :links="notifications.links" class="mt-5" />
    </StudentLayout>
</template>
