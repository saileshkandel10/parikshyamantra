<script setup>
import { inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import InstitutionLayout from '@/Layouts/InstitutionLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';

const props = defineProps({
    organization: { type: Object, required: true },
    schedules: { type: Array, default: () => [] },
    groups: { type: Array, default: () => [] },
    tests: { type: Array, default: () => [] },
    canManage: { type: Boolean, default: false },
});
const route = inject('route');
const slug = props.organization.slug;
const editing = ref(null);

const form = useForm({
    title: '', exam_test_id: '', group_id: '', starts_at: '', ends_at: '',
    venue: '', mode: 'online', instructions: '', status: 'scheduled',
});
function reset() { editing.value = null; form.reset(); form.mode = 'online'; form.status = 'scheduled'; }
function edit(s) {
    editing.value = s.id;
    form.title = s.title; form.exam_test_id = s.exam_test_id ?? '';
    form.group_id = s.student_group_id ?? '';
    form.starts_at = s.starts_at ? s.starts_at.slice(0, 16) : '';
    form.ends_at = s.ends_at ? s.ends_at.slice(0, 16) : '';
    form.venue = s.venue ?? ''; form.mode = s.mode;
    form.instructions = s.instructions ?? ''; form.status = s.status;
}
function submit() {
    const url = editing.value
        ? route('institution.org.schedules.update', [slug, editing.value])
        : route('institution.org.schedules.store', slug);
    form[editing.value ? 'patch' : 'post'](url, { preserveScroll: true, onSuccess: reset });
}
function remove(s) {
    if (confirm(`Delete schedule "${s.title}"?`)) {
        router.delete(route('institution.org.schedules.destroy', [slug, s.id]), { preserveScroll: true });
    }
}
const fmtDate = (v) => (v ? new Date(v).toLocaleString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—');
</script>

<template>
    <Head :title="`${organization.name} schedules`" />
    <InstitutionLayout>
        <PageHeader title="Examination schedules" subtitle="Students in the group are notified when a schedule is created." />

        <AppCard v-if="canManage" class="mb-6">
            <template #header><h3>{{ editing ? 'Edit schedule' : 'New schedule' }}</h3></template>
            <form class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="submit">
                <AppInput v-model="form.title" label="Title" required :error="form.errors.title" />
                <AppSelect v-model="form.group_id" label="Group"
                    :options="[{ value: '', label: 'Whole institution' }, ...groups.map((g) => ({ value: g.id, label: g.name_en }))]" />
                <AppSelect v-model="form.exam_test_id" label="Linked test (optional)"
                    :options="[{ value: '', label: 'None' }, ...tests.map((t) => ({ value: t.id, label: t.title_en }))]" />
                <AppInput v-model="form.starts_at" label="Starts at" type="datetime-local" required :error="form.errors.starts_at" />
                <AppInput v-model="form.ends_at" label="Ends at" type="datetime-local" :error="form.errors.ends_at" />
                <AppSelect v-model="form.mode" label="Mode"
                    :options="[{ value: 'online', label: 'Online' }, { value: 'offline', label: 'Offline' }]" />
                <AppInput v-model="form.venue" label="Venue" :error="form.errors.venue" />
                <AppSelect v-model="form.status" label="Status"
                    :options="[{ value: 'scheduled', label: 'Scheduled' }, { value: 'completed', label: 'Completed' }, { value: 'cancelled', label: 'Cancelled' }]" />
                <div class="sm:col-span-2 lg:col-span-3">
                    <AppTextarea v-model="form.instructions" label="Instructions" :error="form.errors.instructions" />
                </div>
                <div class="flex gap-2">
                    <AppButton type="submit" :loading="form.processing">{{ editing ? 'Save schedule' : 'Create & notify' }}</AppButton>
                    <AppButton v-if="editing" variant="ghost" @click="reset">Cancel</AppButton>
                </div>
            </form>
        </AppCard>

        <AppCard :padded="false">
            <template #header><h3>Schedules ({{ schedules.length }})</h3></template>
            <ul v-if="schedules.length" class="divide-y divide-line">
                <li v-for="s in schedules" :key="s.id" class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                    <div>
                        <p class="text-sm font-semibold text-heading">{{ s.title }}</p>
                        <p class="mt-1 text-sm text-body">
                            {{ fmtDate(s.starts_at) }} · {{ s.mode }}
                            <span v-if="s.venue">· {{ s.venue }}</span>
                            <span v-if="s.group">· {{ s.group.name_en }}</span>
                            <span v-if="s.test">· {{ s.test.title_en }}</span>
                        </p>
                    </div>
                    <div class="flex items-center gap-3">
                        <AppBadge :variant="s.status === 'scheduled' ? 'success' : 'neutral'" class="capitalize">{{ s.status }}</AppBadge>
                        <template v-if="canManage">
                            <button type="button" class="min-h-[40px] text-sm font-semibold text-primary" @click="edit(s)">Edit</button>
                            <button type="button" class="min-h-[40px] text-sm font-semibold text-red-600" @click="remove(s)">Delete</button>
                        </template>
                    </div>
                </li>
            </ul>
            <div v-else class="p-5">
                <AppEmptyState title="No schedules yet" description="Create an examination schedule for a group or the whole institution." />
            </div>
        </AppCard>
    </InstitutionLayout>
</template>
