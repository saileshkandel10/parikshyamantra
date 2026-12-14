<script setup>
import { inject, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppSelect from '@/Components/AppSelect.vue';
const props = defineProps({ plans: Array, mine: Array, organizations: Array, institutionPlans: Array });
const route = inject('route');
const fmt = (n) => 'NPR ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
const orgId = ref(props.organizations[0]?.id ?? '');
const add = (type, id, organization_id = null) =>
    router.post(route('student.cart.add'), { type, id, organization_id });
</script>
<template>
    <Head title="Subscriptions" />
    <StudentLayout>
        <PageHeader title="Subscriptions" subtitle="All-access student plans and institutional packages. Renewal extends your current end date." />
        <h2 class="mb-3 font-bold text-heading">My subscriptions</h2>
        <AppEmptyState v-if="!mine.length" title="No subscriptions yet" description="Choose a plan below." />
        <div v-else class="mb-8 grid gap-4 sm:grid-cols-2">
            <AppCard v-for="s in mine" :key="s.id">
                <div class="flex justify-between gap-2"><strong class="text-heading">{{ s.plan }}</strong>
                    <AppBadge class="capitalize">{{ s.status }}</AppBadge></div>
                <p class="mt-1 text-sm">{{ s.starts_at }} → {{ s.ends_at }}
                    <span v-if="s.status === 'active'">({{ s.days_left }} days left)</span></p>
                <AppButton class="mt-3" variant="outline" @click="add('student_subscription', s.plan_id)">Renew</AppButton>
            </AppCard>
        </div>
        <h2 class="mb-3 font-bold text-heading">Student plans</h2>
        <AppEmptyState v-if="!plans.length" title="No student plans configured" description="Admin can create plans in Finance → Student plans." />
        <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <AppCard v-for="p in plans" :key="p.id" class="flex flex-col">
                <strong class="text-heading">{{ p.name_en }}</strong>
                <p class="text-sm">{{ p.duration_days }} days</p>
                <ul class="mt-2 space-y-1 text-sm">
                    <li v-if="p.features?.all_courses">• All paid courses</li>
                    <li v-if="p.features?.all_tests">• All paid tests</li>
                    <li v-if="p.features?.all_materials">• All paid materials</li>
                </ul>
                <p class="mb-3 mt-auto pt-4 text-lg font-bold text-heading">{{ fmt(p.price) }}</p>
                <AppButton @click="add('student_subscription', p.id)">Subscribe / renew</AppButton>
            </AppCard>
        </div>
        <template v-if="organizations.length">
            <h2 class="mb-3 mt-10 font-bold text-heading">Institutional packages</h2>
            <AppCard class="mb-4 max-w-md">
                <AppSelect v-model="orgId" label="Institution"
                    :options="organizations.map(o => ({ value: o.id, label: o.name }))" />
            </AppCard>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <AppCard v-for="p in institutionPlans" :key="p.id" class="flex flex-col">
                    <strong class="text-heading">{{ p.name_en }}</strong>
                    <p class="text-sm">{{ p.duration_days }} days · up to {{ p.student_limit ?? '∞' }} students,
                        {{ p.teacher_limit ?? '∞' }} teachers</p>
                    <p class="mb-3 mt-auto pt-4 text-lg font-bold text-heading">{{ fmt(p.price) }}</p>
                    <AppButton @click="add('institution_subscription', p.id, orgId)">Buy / renew for institution</AppButton>
                </AppCard>
            </div>
        </template>
    </StudentLayout>
</template>
