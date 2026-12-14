<script setup>
import { Head } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
defineProps({ orders: Object });
const fmt = (d) => d ? new Date(d).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—';
</script>
<template>
    <Head title="Orders & payments" />
    <StudentLayout>
        <PageHeader title="Orders & payments" subtitle="Your purchase history. Online checkout arrives in the payments phase — paid courses and tests stay locked until then." />
        <AppEmptyState v-if="!orders.data.length" title="No orders yet"
            description="When payments are enabled, your course and test purchases will appear here." />
        <AppCard v-else class="!p-0 overflow-hidden">
            <ul class="divide-y divide-line">
                <li v-for="o in orders.data" :key="o.id" class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <div class="min-w-0">
                        <p class="truncate font-medium text-heading">{{ o.item_title ?? o.item_type }}</p>
                        <p class="text-[13px]">{{ o.order_number }} · {{ fmt(o.created_at) }}<span v-if="o.payment_method"> · {{ o.payment_method }}</span></p>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="font-semibold text-heading">{{ o.currency }} {{ o.amount }}</span>
                        <AppBadge class="capitalize">{{ o.status }}</AppBadge>
                    </div>
                </li>
            </ul>
        </AppCard>
        <AppPagination :links="orders.links" class="mt-5" />
    </StudentLayout>
</template>
