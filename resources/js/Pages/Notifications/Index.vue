<script setup>
import { inject, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
const props = defineProps({ notifications: Object, unreadCount: Number, filters: Object, categories: Array });
const route = inject('route');
const category = ref(props.filters?.category || '');
function apply() { router.get(route('notifications.index'), { category: category.value || undefined }, { preserveState: true, replace: true }); }
const fmt = (d) => d ? new Date(d).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '';
</script>
<template>
    <Head title="Notifications" />
    <PublicLayout>
        <section class="mx-auto w-full max-w-4xl px-4 py-10 sm:px-6 lg:px-8">
            <PageHeader title="Notifications" :subtitle="unreadCount ? `${unreadCount} unread` : 'You are all caught up.'">
                <template #actions>
                    <select v-model="category" aria-label="Category" class="min-h-[44px] rounded-xl border border-line px-3 capitalize" @change="apply">
                        <option value="">All categories</option>
                        <option v-for="c in categories" :key="c" :value="c">{{ c }}</option>
                    </select>
                    <AppButton v-if="unreadCount" variant="outline"
                        @click="router.post(route('notifications.read-all'), {}, { preserveScroll: true })">Mark all read</AppButton>
                </template>
            </PageHeader>
            <AppEmptyState v-if="!notifications.data.length" title="No notifications" description="Updates will appear here." />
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
                        <div class="mt-2 flex gap-3">
                            <Link v-if="n.data?.url" :href="n.data.url" class="text-sm font-semibold text-primary">Open →</Link>
                            <button v-if="!n.read_at" type="button" class="text-sm font-semibold text-primary"
                                @click="router.post(route('notifications.read', n.id), {}, { preserveScroll: true })">Mark read</button>
                        </div>
                    </li>
                </ul>
            </AppCard>
            <AppPagination :links="notifications.links" class="mt-5" />
        </section>
    </PublicLayout>
</template>
