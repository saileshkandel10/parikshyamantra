<script setup>
import { inject } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import InstitutionLayout from '@/Layouts/InstitutionLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';

const props = defineProps({
    organization: { type: Object, required: true },
    current: { type: Object, default: null },
    history: { type: Array, default: () => [] },
    plans: { type: Array, default: () => [] },
    limits: { type: Object, default: null },
    canPay: { type: Boolean, default: false },
});
const route = inject('route');
const slug = props.organization.slug;

function upgrade(plan) {
    if (confirm(`Request the ${plan.name_en} plan? An invoice will be issued; it activates after the platform admin confirms payment.`)) {
        router.post(route('institution.org.subscription.upgrade', slug), { plan_id: plan.id });
    }
}
const fmtDate = (v) => (v ? new Date(v).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const money = (v) => `NPR ${Number(v).toLocaleString('en-IN')}`;
</script>

<template>
    <Head :title="`${organization.name} subscription`" />
    <InstitutionLayout>
        <PageHeader title="Subscription" subtitle="Plan limits control how many students and teachers you can add." />

        <AppCard class="mb-6">
            <template #header><h3>Current plan</h3></template>
            <div v-if="current" class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p class="text-lg font-bold text-heading">{{ current.plan?.name_en }}</p>
                    <p class="text-sm capitalize text-body">
                        {{ current.status }} · {{ fmtDate(current.starts_at) }} – {{ fmtDate(current.ends_at) }}
                        <span v-if="current.trial_ends_at">· trial ends {{ fmtDate(current.trial_ends_at) }}</span>
                    </p>
                </div>
                <div v-if="limits" class="text-sm text-body">
                    <p>Students <strong class="text-heading">{{ limits.students_used }}</strong><span v-if="limits.student_limit"> / {{ limits.student_limit }}</span></p>
                    <p>Teachers <strong class="text-heading">{{ limits.teachers_used }}</strong><span v-if="limits.teacher_limit"> / {{ limits.teacher_limit }}</span></p>
                </div>
            </div>
            <AppEmptyState v-else title="No active subscription" description="Choose a plan below to continue adding students and teachers." />
        </AppCard>

        <div class="grid gap-4 md:grid-cols-3">
            <AppCard v-for="plan in plans" :key="plan.id">
                <div class="flex items-start justify-between gap-3">
                    <h3>{{ plan.name_en }}</h3>
                    <AppBadge v-if="current?.subscription_plan_id === plan.id" variant="success">Current</AppBadge>
                </div>
                <p v-if="plan.name_ne" class="text-sm text-body">{{ plan.name_ne }}</p>
                <p class="mt-3 text-[28px] font-bold leading-none text-heading">{{ money(plan.price) }}</p>
                <p class="mt-1 text-sm text-body">per {{ plan.duration_days }} days</p>
                <ul class="mt-4 space-y-1 text-sm text-body">
                    <li>{{ plan.student_limit ? `Up to ${plan.student_limit} students` : 'Unlimited students' }}</li>
                    <li>{{ plan.teacher_limit ? `Up to ${plan.teacher_limit} teachers` : 'Unlimited teachers' }}</li>
                    <li v-for="(feature, i) in plan.features ?? []" :key="i">{{ feature }}</li>
                </ul>
                <AppButton v-if="canPay && current?.subscription_plan_id !== plan.id" class="mt-5" @click="upgrade(plan)">
                    {{ Number(plan.price) === 0 ? 'Switch to Free' : 'Upgrade — get invoice' }}
                </AppButton>
            </AppCard>
        </div>
        <p class="mt-4 text-sm text-body">
            Payment is manual for now: upgrading issues an invoice, and the plan activates once the platform admin confirms your payment.
        </p>

        <AppCard v-if="history.length" class="mt-6" :padded="false">
            <template #header><h3>Subscription history</h3></template>
            <ul class="divide-y divide-line">
                <li v-for="sub in history" :key="sub.id" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                    <p class="text-sm font-semibold text-heading">{{ sub.plan?.name_en }}</p>
                    <p class="text-sm capitalize text-body">{{ sub.status }} · {{ fmtDate(sub.starts_at) }} – {{ fmtDate(sub.ends_at) }}</p>
                </li>
            </ul>
        </AppCard>
    </InstitutionLayout>
</template>
