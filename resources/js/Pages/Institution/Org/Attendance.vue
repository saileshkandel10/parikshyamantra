<script setup>
import { computed, inject, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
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
    sessions: { type: Array, default: () => [] },
    groups: { type: Array, default: () => [] },
    students: { type: Array, default: () => [] },
    groupRosters: { type: Object, default: () => ({}) },
    attendancePercent30d: { type: Number, default: null },
    canMark: { type: Boolean, default: false },
});
const route = inject('route');
const slug = props.organization.slug;

const form = useForm({
    title: '', session_date: new Date().toISOString().slice(0, 10),
    group_id: '', records: [],
});
const roster = computed(() => (form.group_id
    ? (props.groupRosters[form.group_id] ?? [])
    : props.students));
watch(roster, (students) => {
    form.records = students.map((s) => ({ user_id: s.id, name: s.name, email: s.email, status: 'present', remarks: '' }));
}, { immediate: true });

function submit() {
    form.transform((data) => ({
        ...data,
        records: data.records.map(({ user_id, status, remarks }) => ({ user_id, status, remarks })),
    })).post(route('institution.org.attendance.store', slug), { preserveScroll: true });
}
const statuses = ['present', 'absent', 'late', 'excused'];
</script>

<template>
    <Head :title="`${organization.name} attendance`" />
    <InstitutionLayout>
        <PageHeader title="Attendance"
            :subtitle="attendancePercent30d !== null ? `${attendancePercent30d}% present in the last 30 days` : 'No attendance recorded in the last 30 days'" />

        <AppCard v-if="canMark" class="mb-6">
            <template #header><h3>Mark attendance</h3></template>
            <form @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-3">
                    <AppInput v-model="form.title" label="Session title" required placeholder="Morning class" :error="form.errors.title" />
                    <AppInput v-model="form.session_date" label="Date" type="date" required :error="form.errors.session_date" />
                    <AppSelect v-model="form.group_id" label="Group"
                        :options="[{ value: '', label: 'All institution students' },
                            ...groups.map((g) => ({ value: g.id, label: `${g.name_en} (${g.code})` }))]" />
                </div>
                <p v-if="form.errors.records" class="mt-3 text-sm text-red-600">{{ form.errors.records }}</p>
                <div v-if="form.records.length" class="mt-4 overflow-x-auto">
                    <table class="w-full min-w-[620px] text-left text-sm">
                        <thead><tr class="border-b border-line text-body">
                            <th class="py-2 pr-4 font-semibold">Student</th>
                            <th v-for="status in statuses" :key="status" class="px-2 py-2 font-semibold capitalize">{{ status }}</th>
                            <th class="py-2 pl-4 font-semibold">Remarks</th>
                        </tr></thead>
                        <tbody>
                            <tr v-for="record in form.records" :key="record.user_id" class="border-b border-line last:border-0">
                                <td class="py-2 pr-4">
                                    <p class="font-semibold text-heading">{{ record.name }}</p>
                                    <p class="text-body">{{ record.email }}</p>
                                </td>
                                <td v-for="status in statuses" :key="status" class="px-2 py-2">
                                    <input v-model="record.status" type="radio" :value="status"
                                        :name="`status-${record.user_id}`" class="h-5 w-5 text-primary"
                                        :aria-label="`${record.name} ${status}`">
                                </td>
                                <td class="py-2 pl-4">
                                    <input v-model="record.remarks" type="text" placeholder="Optional"
                                        class="min-h-[40px] w-full rounded-lg border border-line bg-surface px-2 text-sm">
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <AppEmptyState v-else class="mt-4" title="No students to mark" description="Add students to the institution or group first." />
                <AppButton v-if="form.records.length" type="submit" class="mt-4" :loading="form.processing">Save attendance</AppButton>
            </form>
        </AppCard>

        <AppCard :padded="false">
            <template #header><h3>Recent sessions</h3></template>
            <ul v-if="sessions.length" class="divide-y divide-line">
                <li v-for="s in sessions" :key="s.id" class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                    <div>
                        <p class="text-sm font-semibold text-heading">{{ s.title }}</p>
                        <p class="text-sm text-body">{{ s.session_date }}<span v-if="s.group"> · {{ s.group.name_en }}</span></p>
                    </div>
                    <AppBadge variant="neutral">{{ s.present }} / {{ s.total }} present</AppBadge>
                </li>
            </ul>
            <div v-else class="p-5">
                <AppEmptyState title="No attendance sessions yet" description="Mark attendance for a group to start tracking." />
            </div>
        </AppCard>
    </InstitutionLayout>
</template>
