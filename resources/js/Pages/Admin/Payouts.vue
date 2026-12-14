<script setup>
import { inject, reactive } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
const props = defineProps({ payouts: Object, canManage: Boolean });
const route = inject('route');
const notes = reactive({});
const fmt = (n) => 'NPR ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
function review(p, decision) {
    if (decision === 'pay' && !confirm(`Mark ${fmt(p.amount)} payout to ${p.user?.name} as paid? This writes a ledger debit.`)) return;
    router.post(route('admin.payouts.review', p.id),
        { action: decision, notes: notes[p.id] || undefined }, { preserveScroll: true });
}
</script>
<template>
    <Head title="Payout requests" />
    <AdminLayout>
        <PageHeader title="Payout requests" subtitle="Approve, reject, or mark paid. Marking paid writes the ledger debit." />
        <AppEmptyState v-if="!payouts.data.length" title="No payout requests" />
        <div v-else class="space-y-4">
            <AppCard v-for="p in payouts.data" :key="p.id">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-semibold text-heading">{{ p.user?.name }} · {{ fmt(p.amount) }}</p>
                        <p class="text-sm capitalize">{{ p.method }} · {{ p.account_name }} · {{ p.account_masked }}</p>
                        <p class="text-sm">Requested {{ new Date(p.requested_at).toLocaleString() }}
                            
                            <span v-if="p.notes"> · {{ p.notes }}</span></p>
                    </div>
                    <AppBadge class="capitalize">{{ p.status }}</AppBadge>
                </div>
                <div v-if="canManage && ['requested','approved'].includes(p.status)"
                    class="mt-4 grid gap-3 md:grid-cols-[1fr_auto] md:items-end">
                    <AppTextarea v-model="notes[p.id]" label="Review notes" />
                    <div class="flex flex-wrap gap-2">
                        <AppButton v-if="p.status === 'requested'" size="sm" variant="outline" @click="review(p, 'approve')">Approve</AppButton>
                        <AppButton size="sm" @click="review(p, 'pay')">Mark paid</AppButton>
                        <AppButton size="sm" variant="outline" @click="review(p, 'reject')">Reject</AppButton>
                    </div>
                </div>
            </AppCard>
        </div>
        <AppPagination :links="payouts.links" class="mt-5" />
    </AdminLayout>
</template>
