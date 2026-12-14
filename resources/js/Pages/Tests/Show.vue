<script setup>
import { computed, inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppAlert from '@/Components/AppAlert.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
import AppPagination from '@/Components/AppPagination.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
const props = defineProps({ portal: String, test: Object, attempts: { type: Object, default: null }, readiness: Array, can: Object });
const route = inject('route');
const Layout = computed(() => props.portal === 'teacher' ? TeacherLayout : AdminLayout);
const comment = ref(''); const confirmAction = ref(null);
function transition(action) {
    router.post(route(`${props.portal}.tests.transition`, props.test.id), { action, comment: comment.value || undefined },
        { preserveScroll: true, onSuccess: () => { comment.value = ''; confirmAction.value = null; } });
}
const commentForm = useForm({ body: '' });
</script>
<template>
<Head :title="test.title_en" /><Layout>
<PageHeader :title="test.title_en" :subtitle="`${test.title_ne} · ${test.duration_minutes} min · ${test.total_marks} marks · ${test.access_type}`">
<template #actions>
<AppButton variant="outline" :href="route(`${portal}.tests.questions`, test.id)">Questions</AppButton>
<AppButton variant="outline" :href="route(`${portal}.tests.preview`, test.id)">Preview</AppButton>
<AppButton v-if="can.update" variant="outline" :href="route(`${portal}.tests.edit`, test.id)">Edit</AppButton>
</template></PageHeader>
<div class="mb-4 flex flex-wrap gap-2"><AppBadge>{{ test.status.replaceAll('_',' ') }}</AppBadge>
<AppBadge variant="secondary">{{ test.visibility }}</AppBadge>
<AppBadge v-if="test.published_version_id" variant="success">Published v{{ test.versions?.find(v=>v.id===test.published_version_id)?.version_number }}</AppBadge>
<AppBadge v-if="test.published_version_id && test.status!=='published'" variant="accent">Unpublished changes — live snapshot unchanged</AppBadge></div>
<AppAlert v-if="readiness.length" variant="warning" class="mb-4"><strong>Publish readiness:</strong><ul class="list-disc pl-5"><li v-for="e in readiness" :key="e">{{ e }}</li></ul></AppAlert>
<div class="grid gap-4 lg:grid-cols-2">
<AppCard><h2 class="mb-3 text-lg">Approval workflow</h2>
<p class="mb-3 text-sm">Draft → Submitted → Under Review → Approved → Published. The creator cannot approve their own test (Super Admin excepted). Publishing creates an immutable snapshot; later edits never change it.</p>
<AppTextarea v-model="comment" label="Review comment (required for reject / correction)" :rows="2" />
<div class="mt-3 flex flex-wrap gap-2">
<AppButton v-if="can.update && ['draft','correction_requested','rejected'].includes(test.status)" @click="transition('submit')">Submit for approval</AppButton>
<AppButton v-if="can.review && test.status==='submitted'" variant="outline" @click="transition('start_review')">Start review</AppButton>
<AppButton v-if="can.review && ['submitted','under_review'].includes(test.status)" @click="transition('approve')">Approve</AppButton>
<AppButton v-if="can.review && ['submitted','under_review'].includes(test.status)" variant="accent" @click="transition('request_correction')">Request correction</AppButton>
<AppButton v-if="can.review && ['submitted','under_review'].includes(test.status)" variant="outline" @click="transition('reject')">Reject</AppButton>
<AppButton v-if="can.publish && test.status==='approved'" @click="confirmAction='publish'">Publish immutable version</AppButton>
<AppButton v-if="can.update && test.status==='published'" variant="outline" @click="transition('archive')">Archive</AppButton>
</div>
<h3 class="mb-2 mt-6 font-semibold">Review comments</h3>
<div v-for="c in test.review_comments" :key="c.id" class="mb-2 rounded-lg bg-[var(--surface)] p-3 text-sm"><strong>{{ c.user?.name }}</strong> · {{ new Date(c.created_at).toLocaleString() }}<p>{{ c.body }}</p></div>
<form class="mt-3" @submit.prevent="commentForm.post(route(`${portal}.tests.comments.store`,test.id),{preserveScroll:true,onSuccess:()=>commentForm.reset()})">
<AppTextarea v-model="commentForm.body" label="Add comment" :rows="2" required /><AppButton class="mt-2" type="submit" variant="outline">Comment</AppButton></form>
</AppCard>
<div class="space-y-4">
<AppCard><h2 class="mb-3 text-lg">Version history</h2>
<p v-if="!test.versions?.length" class="text-sm">No published version yet.</p>
<div v-for="v in test.versions" :key="v.id" class="mb-2 text-sm">v{{ v.version_number }} · {{ new Date(v.created_at).toLocaleString() }} · <code class="text-xs">{{ v.content_hash.slice(0,12) }}…</code>
<AppBadge v-if="v.id===test.published_version_id" variant="success">live</AppBadge></div></AppCard>
<AppCard v-if="attempts"><div class="mb-3 flex items-center justify-between"><h2 class="text-lg">Attempts & results</h2>
<AppButton size="sm" variant="outline" @click="router.post(route(`${portal}.tests.release-results`,test.id),{},{preserveScroll:true})">Release results</AppButton></div>
<p v-if="!attempts.data.length" class="text-sm">No attempts yet.</p>
<div v-for="a in attempts.data" :key="a.id" class="mb-2 flex flex-wrap gap-2 text-sm">
<span class="flex-1">{{ a.user?.name }} ({{ a.user?.email }}) · attempt {{ a.attempt_number }}</span>
<AppBadge>{{ a.status.replaceAll('_',' ') }}</AppBadge>
<span v-if="a.score!==null">{{ a.score }}/{{ a.total_marks }} ({{ a.percentage }}%)</span>
<span>{{ a.result_released_at ? 'released' : 'not released' }}</span></div>
<AppPagination :links="attempts.links" /></AppCard>
</div></div>
<ConfirmModal :model-value="confirmAction==='publish'" title="Publish test?" message="This creates an immutable published snapshot. Later edits will not change what students attempt until you publish a new version."
confirm-label="Publish" @update:model-value="confirmAction=null" @confirm="transition('publish')" />
</Layout></template>
