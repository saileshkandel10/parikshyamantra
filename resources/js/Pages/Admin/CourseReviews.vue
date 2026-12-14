<script setup>
import { inject, reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
const props = defineProps({ courses: Object });
const route = inject('route');
const comments = reactive({});
function act(course, action) {
    router.post(route('admin.courses.workflow', course.id),
        { action, comment: comments[course.id] || undefined }, { preserveScroll: true });
}
</script>
<template>
    <Head title="Course reviews" />
    <AdminLayout>
        <PageHeader title="Course review queue" subtitle="Submitted, under-review and approved courses awaiting a decision." />
        <AppEmptyState v-if="!courses.data.length" title="Queue is clear" description="No courses are waiting for review." />
        <div v-else class="space-y-4">
            <AppCard v-for="c in courses.data" :key="c.id">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <Link :href="route('admin.courses.show', c.id)" class="font-semibold text-heading hover:text-primary">{{ c.title_en }}</Link>
                        <p class="text-sm">Owner: {{ c.owner?.name ?? c.teacher?.name ?? 'Platform' }}
                            · {{ c.access_type }}<span v-if="c.access_type === 'paid'"> · {{ c.currency }} {{ c.price }}</span>
                            · {{ c.lessons_count }} lesson(s) · {{ c.sections_count }} section(s)
                            · shares {{ c.share_total }}%</p>
                        <p v-if="c.examination" class="text-sm">{{ c.examination.name_en }}</p>
                    </div>
                    <AppBadge class="capitalize">{{ c.status.replaceAll('_',' ') }}</AppBadge>
                </div>
                <ul v-if="c.problems.length" class="mt-3 list-disc rounded-xl bg-surface px-6 py-3 text-sm">
                    <li v-for="(problem, i) in c.problems" :key="i">{{ problem }}</li>
                </ul>
                <p v-if="c.is_own" class="mt-3 text-sm">You own this course — another reviewer must approve and publish it.</p>
                <div class="mt-4 grid gap-3 md:grid-cols-[1fr_auto] md:items-end">
                    <AppTextarea v-model="comments[c.id]" label="Review comment (required to reject or request changes)" />
                    <div class="flex flex-wrap gap-2">
                        <AppButton v-if="c.status === 'submitted'" size="sm" variant="outline" @click="act(c, 'start_review')">Start review</AppButton>
                        <AppButton v-if="['submitted','under_review'].includes(c.status)" size="sm" :disabled="c.is_own" @click="act(c, 'approve')">Approve</AppButton>
                        <AppButton v-if="c.status === 'approved'" size="sm" :disabled="c.is_own || c.problems.length > 0" @click="act(c, 'publish')">Publish</AppButton>
                        <AppButton size="sm" variant="outline" @click="act(c, 'request_changes')">Request changes</AppButton>
                        <AppButton size="sm" variant="outline" @click="act(c, 'reject')">Reject</AppButton>
                    </div>
                </div>
            </AppCard>
        </div>
        <AppPagination :links="courses.links" class="mt-5" />
    </AdminLayout>
</template>
