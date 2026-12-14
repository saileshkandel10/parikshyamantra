<script setup>
import { inject } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
defineProps({ invitations: Array });
const route = inject('route');
function respond(inv, decision) {
    router.post(route('teacher.invitations.respond', inv.id), { decision }, { preserveScroll: true });
}
</script>
<template>
    <Head title="Course invitations" />
    <TeacherLayout>
        <PageHeader title="Course invitations" subtitle="Co-instructor and assistant invitations from course owners." />
        <AppEmptyState v-if="!invitations.length" title="No pending invitations" description="Invitations to join a course team will appear here." />
        <div v-else class="space-y-4">
            <AppCard v-for="inv in invitations" :key="inv.id">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="font-semibold text-heading">{{ inv.course?.title_en }}</p>
                        <p class="text-sm capitalize">{{ inv.instructor_role.replaceAll('_',' ') }}
                            · {{ inv.revenue_share_percent }}% revenue share
                            <span v-if="inv.inviter"> · invited by {{ inv.inviter.name }}</span></p>
                    </div>
                    <AppBadge class="capitalize">{{ inv.course?.status }}</AppBadge>
                </div>
                <div class="mt-4 flex gap-2">
                    <AppButton size="sm" @click="respond(inv, 'accept')">Accept</AppButton>
                    <AppButton size="sm" variant="outline" @click="respond(inv, 'decline')">Decline</AppButton>
                </div>
            </AppCard>
        </div>
    </TeacherLayout>
</template>
