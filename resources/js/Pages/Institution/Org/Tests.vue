<script setup>
import { inject } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import InstitutionLayout from '@/Layouts/InstitutionLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';

const props = defineProps({
    organization: { type: Object, required: true },
    orgTests: { type: Array, default: () => [] },
    assignableTests: { type: Array, default: () => [] },
    assignments: { type: Array, default: () => [] },
    groups: { type: Array, default: () => [] },
    students: { type: Array, default: () => [] },
    canAssign: { type: Boolean, default: false },
    canManage: { type: Boolean, default: false },
});
const route = inject('route');
const slug = props.organization.slug;

const form = useForm({ exam_test_id: '', group_id: '', user_id: '', due_at: '' });
function assign() {
    form.post(route('institution.org.tests.assign', slug),
        { preserveScroll: true, onSuccess: () => form.reset() });
}
function unassign(a) {
    if (confirm('Remove this test assignment?')) {
        router.delete(route('institution.org.tests.unassign', [slug, a.id]), { preserveScroll: true });
    }
}
const fmtDate = (v) => (v ? new Date(v).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '—');
</script>

<template>
    <Head :title="`${organization.name} tests`" />
    <InstitutionLayout>
        <PageHeader title="Tests" subtitle="Institution tests are visible only to your members. Assign them to groups or individual students.">
            <template #actions>
                <AppButton v-if="canManage" :href="route('teacher.tests.create')">Create test</AppButton>
            </template>
        </PageHeader>
        <p v-if="canManage" class="mb-6 text-sm text-body">
            In the test builder, choose visibility <strong>Organization</strong> and select
            <strong>{{ organization.name }}</strong> so only your members can attempt it.
        </p>

        <AppCard v-if="canAssign" class="mb-6">
            <template #header><h3>Assign test</h3></template>
            <form class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5" @submit.prevent="assign">
                <AppSelect v-model="form.exam_test_id" label="Test" required :error="form.errors.exam_test_id"
                    :options="[{ value: '', label: 'Select test' },
                        ...assignableTests.map((t) => ({ value: t.id, label: `${t.title_en} (${t.visibility})` }))]" />
                <AppSelect v-model="form.group_id" label="Group"
                    :options="[{ value: '', label: 'Whole institution' },
                        ...groups.map((g) => ({ value: g.id, label: g.name_en }))]" />
                <AppSelect v-model="form.user_id" label="Or one student"
                    :options="[{ value: '', label: 'Not individual' },
                        ...students.map((s) => ({ value: s.id, label: s.name }))]" />
                <AppInput v-model="form.due_at" label="Due at" type="datetime-local" :error="form.errors.due_at" />
                <div class="flex items-end"><AppButton type="submit" :loading="form.processing">Assign & notify</AppButton></div>
            </form>
        </AppCard>

        <div class="grid gap-6 lg:grid-cols-2">
            <AppCard :padded="false">
                <template #header><h3>Institution tests ({{ orgTests.length }})</h3></template>
                <ul v-if="orgTests.length" class="divide-y divide-line">
                    <li v-for="t in orgTests" :key="t.id" class="px-5 py-4">
                        <p class="text-sm font-semibold text-heading">{{ t.title_en }}</p>
                        <p class="mt-1 text-sm capitalize text-body">
                            {{ t.status }} · {{ t.test_type }} · {{ t.test_questions_count }} questions · {{ t.attempts_count }} attempts
                        </p>
                    </li>
                </ul>
                <div v-else class="p-5">
                    <AppEmptyState title="No institution tests yet" description="Create a test with organization visibility, then assign it here." />
                </div>
            </AppCard>

            <AppCard :padded="false">
                <template #header><h3>Assignments ({{ assignments.length }})</h3></template>
                <ul v-if="assignments.length" class="divide-y divide-line">
                    <li v-for="a in assignments" :key="a.id" class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                        <div>
                            <p class="text-sm font-semibold text-heading">{{ a.test?.title_en }}</p>
                            <p class="text-sm text-body">
                                {{ a.user ? `Student: ${a.user.name}` : a.group ? `Group: ${a.group.name_en}` : 'Whole institution' }}
                                <span v-if="a.due_at">· due {{ fmtDate(a.due_at) }}</span>
                            </p>
                        </div>
                        <button v-if="canAssign" type="button" class="min-h-[40px] text-sm font-semibold text-red-600" @click="unassign(a)">Remove</button>
                    </li>
                </ul>
                <div v-else class="p-5">
                    <AppEmptyState title="No assignments yet" description="Assigned students are notified and see the test in their portal." />
                </div>
            </AppCard>
        </div>
    </InstitutionLayout>
</template>
