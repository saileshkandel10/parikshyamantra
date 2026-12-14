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
import StatCard from '@/Components/StatCard.vue';

const props = defineProps({
    organization: { type: Object, required: true },
    group: { type: Object, required: true },
    students: { type: Array, default: () => [] },
    teachers: { type: Array, default: () => [] },
    orgStudents: { type: Array, default: () => [] },
    orgTeachers: { type: Array, default: () => [] },
    courseAssignments: { type: Array, default: () => [] },
    testAssignments: { type: Array, default: () => [] },
    attendancePercent: { type: Number, default: null },
    avgScore: { type: Number, default: null },
    canManage: { type: Boolean, default: false },
    examinations: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
});
const route = inject('route');
const slug = props.organization.slug;
const gid = props.group.id;

const studentForm = useForm({ user_id: '' });
const teacherForm = useForm({ user_id: '', is_lead: false });
function addStudent() {
    studentForm.post(route('institution.org.groups.students.store', [slug, gid]),
        { preserveScroll: true, onSuccess: () => studentForm.reset() });
}
function addTeacher() {
    teacherForm.post(route('institution.org.groups.teachers.store', [slug, gid]),
        { preserveScroll: true, onSuccess: () => teacherForm.reset() });
}
function removeStudent(s) {
    if (confirm(`Remove ${s.name} from this group?`)) {
        router.delete(route('institution.org.groups.students.destroy', [slug, gid, s.id]), { preserveScroll: true });
    }
}
function removeTeacher(t) {
    if (confirm(`Remove ${t.name} from this group?`)) {
        router.delete(route('institution.org.groups.teachers.destroy', [slug, gid, t.id]), { preserveScroll: true });
    }
}

const editing = ref(false);
const form = useForm({
    name_en: props.group.name_en, name_ne: props.group.name_ne ?? '', code: props.group.code,
    description: props.group.description ?? '',
    examination_id: props.group.examination_id ?? '', examination_category_id: props.group.examination_category_id ?? '',
    starts_on: props.group.starts_on ?? '', ends_on: props.group.ends_on ?? '', status: props.group.status,
});
function saveGroup() {
    form.patch(route('institution.org.groups.update', [slug, gid]),
        { preserveScroll: true, onSuccess: () => { editing.value = false; } });
}
function deleteGroup() {
    if (confirm('Archive this group? Students and teachers keep their institution membership.')) {
        router.delete(route('institution.org.groups.destroy', [slug, gid]));
    }
}
</script>

<template>
    <Head :title="group.name_en" />
    <InstitutionLayout>
        <PageHeader :title="group.name_en" :subtitle="`Code ${group.code} · ${group.status}`">
            <template #actions>
                <Link :href="route('institution.org.groups', slug)" class="text-sm font-semibold text-primary">All groups</Link>
                <AppButton v-if="canManage" variant="outline" @click="editing = !editing">{{ editing ? 'Close' : 'Edit group' }}</AppButton>
            </template>
        </PageHeader>

        <AppCard v-if="editing && canManage" class="mb-6">
            <form class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="saveGroup">
                <AppInput v-model="form.name_en" label="Name (English)" required :error="form.errors.name_en" />
                <AppInput v-model="form.name_ne" label="Name (Nepali)" :error="form.errors.name_ne" />
                <AppInput v-model="form.code" label="Code" required :error="form.errors.code" />
                <AppSelect v-model="form.examination_category_id" label="Category"
                    :options="[{ value: '', label: 'None' }, ...categories.map((c) => ({ value: c.id, label: c.name_en }))]" />
                <AppSelect v-model="form.examination_id" label="Examination"
                    :options="[{ value: '', label: 'None' }, ...examinations.map((e) => ({ value: e.id, label: e.name_en }))]" />
                <AppSelect v-model="form.status" label="Status"
                    :options="[{ value: 'active', label: 'Active' }, { value: 'completed', label: 'Completed' }, { value: 'archived', label: 'Archived' }]" />
                <AppInput v-model="form.starts_on" label="Starts on" type="date" :error="form.errors.starts_on" />
                <AppInput v-model="form.ends_on" label="Ends on" type="date" :error="form.errors.ends_on" />
                <div class="flex items-end gap-2">
                    <AppButton type="submit" :loading="form.processing">Save</AppButton>
                    <AppButton variant="ghost" @click="deleteGroup">Archive group</AppButton>
                </div>
            </form>
        </AppCard>

        <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
            <StatCard label="Students" :value="students.length" />
            <StatCard label="Teachers" :value="teachers.length" />
            <StatCard label="Average score" :value="avgScore !== null ? `${avgScore}%` : 'No attempts'" />
            <StatCard label="Institution attendance" :value="attendancePercent !== null ? `${attendancePercent}%` : 'No records'" />
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <AppCard>
                <template #header><h3>Teachers</h3></template>
                <form v-if="canManage" class="mb-4 grid gap-3 sm:grid-cols-3" @submit.prevent="addTeacher">
                    <AppSelect v-model="teacherForm.user_id" label="Teacher" required
                        :options="[{ value: '', label: 'Select teacher' }, ...orgTeachers.map((t) => ({ value: t.id, label: t.name }))]" />
                    <label class="flex min-h-[44px] items-end gap-2 pb-2 text-sm font-medium text-heading">
                        <input v-model="teacherForm.is_lead" type="checkbox" class="h-5 w-5 text-primary"> Lead teacher
                    </label>
                    <div class="flex items-end"><AppButton type="submit" :loading="teacherForm.processing">Assign</AppButton></div>
                </form>
                <ul v-if="teachers.length" class="divide-y divide-line">
                    <li v-for="t in teachers" :key="t.id" class="flex items-center justify-between gap-3 py-3">
                        <div>
                            <p class="text-sm font-semibold text-heading">{{ t.name }} <AppBadge v-if="t.is_lead" class="ml-1">Lead</AppBadge></p>
                            <p class="text-sm text-body">{{ t.email }}</p>
                        </div>
                        <button v-if="canManage" type="button" class="min-h-[40px] text-sm font-semibold text-red-600" @click="removeTeacher(t)">Remove</button>
                    </li>
                </ul>
                <AppEmptyState v-else title="No teachers assigned" description="Assign one or more institution teachers to this group." />
            </AppCard>

            <AppCard>
                <template #header><h3>Assigned courses & tests</h3></template>
                <p class="text-sm font-semibold text-heading">Courses</p>
                <ul v-if="courseAssignments.length" class="mb-4 divide-y divide-line">
                    <li v-for="a in courseAssignments" :key="a.id" class="py-2 text-sm">{{ a.course?.title_en }}</li>
                </ul>
                <p v-else class="mb-4 text-sm text-body">No courses assigned to this group yet.</p>
                <p class="text-sm font-semibold text-heading">Tests</p>
                <ul v-if="testAssignments.length" class="divide-y divide-line">
                    <li v-for="a in testAssignments" :key="a.id" class="py-2 text-sm">{{ a.test?.title_en }}</li>
                </ul>
                <p v-else class="text-sm text-body">No tests assigned to this group yet.</p>
                <div class="mt-4 flex gap-4">
                    <Link :href="route('institution.org.courses', slug)" class="text-sm font-semibold text-primary">Assign course</Link>
                    <Link :href="route('institution.org.tests', slug)" class="text-sm font-semibold text-primary">Assign test</Link>
                </div>
            </AppCard>
        </div>

        <AppCard class="mt-6" :padded="false">
            <template #header>
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h3>Students ({{ students.length }})</h3>
                    <form v-if="canManage" class="flex items-end gap-3" @submit.prevent="addStudent">
                        <AppSelect v-model="studentForm.user_id" label="Add student" required
                            :options="[{ value: '', label: 'Select student' }, ...orgStudents.map((s) => ({ value: s.id, label: `${s.name} (${s.email})` }))]" />
                        <AppButton type="submit" :loading="studentForm.processing">Add</AppButton>
                    </form>
                </div>
            </template>
            <div v-if="students.length" class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead><tr class="border-b border-line text-body">
                        <th class="px-5 py-3 font-semibold">Student</th>
                        <th class="px-5 py-3 font-semibold">Avg score</th>
                        <th class="px-5 py-3 font-semibold">Attendance</th>
                        <th class="px-5 py-3 font-semibold">Actions</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="s in students" :key="s.id" class="border-b border-line last:border-0">
                            <td class="px-5 py-3">
                                <p class="font-semibold text-heading">{{ s.name }}</p>
                                <p class="text-body">{{ s.email }}</p>
                            </td>
                            <td class="px-5 py-3">{{ s.avg_score !== null ? `${s.avg_score}%` : '—' }}</td>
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
                <AppEmptyState title="No students in this group" description="Add institution students, or bulk-import with this group code." />
            </div>
        </AppCard>
    </InstitutionLayout>
</template>
