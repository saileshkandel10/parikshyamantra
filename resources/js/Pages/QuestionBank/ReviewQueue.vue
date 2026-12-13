<script setup>
import { computed, inject } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';

const props = defineProps({
    portal: { type: String, required: true },
    questions: { type: Object, required: true },
    filter: { type: String, default: null },
    canAssign: { type: Boolean, default: false },
});
const route = inject('route');
const Layout = computed(() => (props.portal === 'teacher' ? TeacherLayout : AdminLayout));
</script>

<template>
    <Head title="Review queue" />
    <component :is="Layout">
        <PageHeader title="Review queue" subtitle="Reviewers see only questions assigned to them. Managers see all submitted / under-review questions." />
        <div v-if="canAssign" class="mb-5 flex flex-wrap gap-2">
            <AppButton size="sm" :variant="!filter ? 'primary' : 'outline'"
                @click="router.get(route(`${portal}.questions.review-queue`))">All pending</AppButton>
            <AppButton size="sm" :variant="filter === 'unassigned' ? 'primary' : 'outline'"
                @click="router.get(route(`${portal}.questions.review-queue`), { filter: 'unassigned' })">Unassigned</AppButton>
        </div>
        <AppCard :padded="false">
            <AppEmptyState v-if="questions.data.length === 0" title="Queue is empty" description="No questions are waiting for your review." />
            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead><tr class="border-b border-line bg-surface text-[12px] uppercase tracking-wide">
                        <th class="px-4 py-3.5 font-bold">Question</th><th class="px-4 py-3.5 font-bold">Subject</th>
                        <th class="px-4 py-3.5 font-bold">Status</th><th class="px-4 py-3.5 font-bold">Assigned to</th>
                        <th class="px-4 py-3.5 font-bold">Submitted</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="q in questions.data" :key="q.id">
                            <td class="max-w-md px-4 py-3">
                                <Link :href="q.show_url" class="font-semibold text-heading hover:text-primary">{{ q.stem_en || q.stem_ne }}</Link>
                                <p class="text-[12px]">by {{ q.owner?.name }} · {{ q.type.replaceAll('_', ' ') }}</p>
                            </td>
                            <td class="px-4 py-3">{{ q.subject?.name_en }}</td>
                            <td class="px-4 py-3"><AppBadge variant="secondary">{{ q.status.replaceAll('_', ' ') }}</AppBadge></td>
                            <td class="px-4 py-3">{{ q.assignees.length ? q.assignees.join(', ') : '— unassigned' }}</td>
                            <td class="px-4 py-3">{{ q.submitted_at }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </AppCard>
        <AppPagination class="mt-5" :links="questions.links" />
    </component>
</template>
