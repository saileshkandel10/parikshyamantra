<script setup>
import { inject, ref } from 'vue';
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
    students: { type: Array, default: () => [] },
    groups: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    importReport: { type: Object, default: null },
    limits: { type: Object, default: null },
    canManage: { type: Boolean, default: false },
    canImport: { type: Boolean, default: false },
});
const route = inject('route');
const slug = props.organization.slug;

const search = ref(props.filters.search ?? '');
const groupId = ref(props.filters.group_id ?? '');
function applyFilters() {
    router.get(route('institution.org.students', slug),
        { search: search.value || undefined, group_id: groupId.value || undefined },
        { preserveState: true, replace: true });
}

const addForm = useForm({ email: '', group_id: '' });
function addStudent() {
    addForm.post(route('institution.org.students.store', slug),
        { preserveScroll: true, onSuccess: () => addForm.reset('email') });
}

const importForm = useForm({ file: null });
function importStudents() {
    importForm.post(route('institution.org.students.import', slug),
        { forceFormData: true, preserveScroll: true });
}

function removeStudent(student) {
    if (confirm(`Remove ${student.name} from this institution? Their account and other institutions stay unchanged.`)) {
        router.delete(route('institution.org.students.destroy', [slug, student.id]), { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="`${organization.name} students`" />
    <InstitutionLayout>
        <PageHeader title="Students"
            :subtitle="limits ? `${limits.students_used} students${limits.student_limit ? ` of ${limits.student_limit} on the ${limits.plan?.name_en ?? ''} plan` : ''}` : ''" />

        <div v-if="importReport" class="mb-6 rounded-2xl border border-line bg-white p-5">
            <h3>Last import report</h3>
            <p class="mt-1 text-sm text-body">
                {{ importReport.created }} created · {{ importReport.attached }} attached to existing accounts · {{ importReport.skipped }} skipped
            </p>
            <ul v-if="importReport.errors?.length" class="mt-3 list-disc space-y-1 pl-5 text-sm text-red-600">
                <li v-for="(error, i) in importReport.errors" :key="i">{{ error }}</li>
            </ul>
            <a v-if="importReport.credentials?.length" :href="route('institution.org.students.import-report', slug)"
                class="mt-3 inline-block text-sm font-semibold text-primary">
                Download temporary passwords (shown once — students must change them)
            </a>
        </div>

        <div class="mb-6 grid gap-6 lg:grid-cols-2">
            <AppCard v-if="canManage">
                <template #header><h3>Add existing student</h3></template>
                <form class="grid gap-4 sm:grid-cols-3" @submit.prevent="addStudent">
                    <AppInput v-model="addForm.email" label="Student email" type="email" required :error="addForm.errors.email" />
                    <AppSelect v-model="addForm.group_id" label="Group (optional)"
                        :options="[{ value: '', label: 'No group' }, ...groups.map((g) => ({ value: g.id, label: `${g.name_en} (${g.code})` }))]" />
                    <div class="flex items-end"><AppButton type="submit" :loading="addForm.processing">Add student</AppButton></div>
                </form>
                <p class="mt-3 text-sm text-body">The same account is reused — students can belong to multiple institutions.</p>
            </AppCard>

            <AppCard v-if="canImport">
                <template #header><h3>Bulk import (CSV / XLSX)</h3></template>
                <form class="flex flex-wrap items-end gap-3" @submit.prevent="importStudents">
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-heading" for="import-file">Import file</label>
                        <input id="import-file" type="file" accept=".csv,.xlsx" class="text-sm" required
                            @input="importForm.file = $event.target.files[0]">
                        <p v-if="importForm.errors.file" class="mt-1 text-sm text-red-600">{{ importForm.errors.file }}</p>
                    </div>
                    <AppButton type="submit" :loading="importForm.processing">Import students</AppButton>
                    <a :href="route('institution.org.students.import-template', slug)"
                        class="inline-flex min-h-[44px] items-center text-sm font-semibold text-primary">Download template</a>
                </form>
                <p class="mt-3 text-sm text-body">Columns: name, email, phone, group_code. Existing emails attach membership only; new students get a temporary password in the report.</p>
            </AppCard>
        </div>

        <AppCard :padded="false">
            <template #header>
                <div class="flex flex-wrap items-end gap-3">
                    <h3 class="mr-auto">Students ({{ students.length }})</h3>
                    <AppInput v-model="search" label="Search" placeholder="Name or email" @keyup.enter="applyFilters" />
                    <AppSelect v-model="groupId" label="Group"
                        :options="[{ value: '', label: 'All groups' }, ...groups.map((g) => ({ value: g.id, label: g.name_en }))]"
                        @change="applyFilters" />
                    <AppButton variant="outline" @click="applyFilters">Filter</AppButton>
                </div>
            </template>
            <div v-if="students.length" class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead><tr class="border-b border-line text-body">
                        <th class="px-5 py-3 font-semibold">Student</th>
                        <th class="px-5 py-3 font-semibold">Groups</th>
                        <th class="px-5 py-3 font-semibold">Avg score</th>
                        <th class="px-5 py-3 font-semibold">Course progress</th>
                        <th class="px-5 py-3 font-semibold">Attendance</th>
                        <th class="px-5 py-3 font-semibold">Actions</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="s in students" :key="s.id" class="border-b border-line last:border-0">
                            <td class="px-5 py-3">
                                <p class="font-semibold text-heading">{{ s.name }}</p>
                                <p class="text-body">{{ s.email }}</p>
                            </td>
                            <td class="px-5 py-3">
                                <AppBadge v-for="g in s.groups" :key="g.id" variant="neutral" class="mr-1">{{ g.code }}</AppBadge>
                                <span v-if="!s.groups.length" class="text-body">—</span>
                            </td>
                            <td class="px-5 py-3">{{ s.avg_score !== null ? `${s.avg_score}% (${s.attempts})` : '—' }}</td>
                            <td class="px-5 py-3">{{ s.progress_percent !== null ? `${s.progress_percent}%` : '—' }}</td>
                            <td class="px-5 py-3">{{ s.attendance_percent !== null ? `${s.attendance_percent}%` : '—' }}</td>
                            <td class="px-5 py-3">
                                <Link :href="route('institution.org.students.show', [slug, s.id])" class="mr-3 font-semibold text-primary">View</Link>
                                <button v-if="canManage" type="button" class="min-h-[40px] font-semibold text-red-600" @click="removeStudent(s)">Remove</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="p-5">
                <AppEmptyState title="No students found" description="Add a student by email or bulk-import a CSV file." />
            </div>
        </AppCard>
    </InstitutionLayout>
</template>
