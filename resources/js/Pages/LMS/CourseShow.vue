<script setup>
import { computed, inject, reactive, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
const props = defineProps({ portal: String, course: Object, enrollmentsCount: Number,
    shareTotal: Number, readinessProblems: Array, canReview: Boolean, canPublish: Boolean,
    canManageInstructors: Boolean, canEdit: Boolean, myInstructor: { type: Object, default: null },
    tests: { type: Array, default: () => [] } });
const route = inject('route');
const Layout = props.portal === 'admin' ? AdminLayout : TeacherLayout;
const c = props.course;
const sections = computed(() => c.sections ?? []);
const unsectioned = computed(() => (c.lessons ?? []).filter(l => !l.course_section_id));
const workflowComment = ref('');
function workflow(action) {
    router.post(route(`${props.portal}.courses.workflow`, c.id),
        { action, comment: workflowComment.value || undefined }, { preserveScroll: true });
}
/* sections */
const sectionForm = useForm({ title_en: '', title_ne: '', description_en: '', description_ne: '', is_published: true });
const editingSection = ref(null);
function submitSection() {
    const opts = { preserveScroll: true, onSuccess: () => { editingSection.value = null; sectionForm.reset(); } };
    if (editingSection.value) sectionForm.patch(route(`${props.portal}.courses.sections.update`, [c.id, editingSection.value]), opts);
    else sectionForm.post(route(`${props.portal}.courses.sections.store`, c.id), opts);
}
function editSection(s) {
    editingSection.value = s.id;
    Object.assign(sectionForm, { title_en: s.title_en, title_ne: s.title_ne ?? '',
        description_en: s.description_en ?? '', description_ne: s.description_ne ?? '', is_published: s.is_published });
}
function moveSection(s, direction) {
    router.post(route(`${props.portal}.courses.sections.move`, [c.id, s.id]), { direction }, { preserveScroll: true });
}
function deleteSection(s) {
    if (confirm(`Delete section "${s.title_en}"? Its lessons become unsectioned.`))
        router.delete(route(`${props.portal}.courses.sections.destroy`, [c.id, s.id]), { preserveScroll: true });
}
/* lessons */
const editingId = ref(null);
const form = useForm({ title_en: '', title_ne: '', description_en: '', description_ne: '',
    lesson_type: 'video', video_url: '', body_en: '', body_ne: '', content_en: '', content_ne: '',
    duration_minutes: '', sort_order: 0, is_free_preview: false, status: 'published',
    course_section_id: '', assignment_id: '', exam_test_id: '', live_class_id: '', file: null });
function startEdit(l) {
    editingId.value = l.id;
    Object.assign(form, { title_en: l.title_en, title_ne: l.title_ne ?? '',
        description_en: l.description_en ?? '', description_ne: l.description_ne ?? '',
        lesson_type: l.lesson_type, video_url: l.video_url ?? '',
        body_en: l.body_en ?? '', body_ne: l.body_ne ?? '',
        content_en: l.content_en ?? '', content_ne: l.content_ne ?? '',
        duration_minutes: l.duration_minutes ?? '', sort_order: l.sort_order,
        is_free_preview: l.is_free_preview, status: l.status,
        course_section_id: l.course_section_id ?? '', assignment_id: l.assignment_id ?? '',
        exam_test_id: l.exam_test_id ?? '', live_class_id: l.live_class_id ?? '', file: null });
}
function cancelEdit() { editingId.value = null; form.reset(); }
function submitLesson() {
    const opts = { preserveScroll: true, forceFormData: true, onSuccess: () => cancelEdit() };
    if (editingId.value) form.post(route(`${props.portal}.courses.lessons.update`, [c.id, editingId.value]),
        { ...opts, _method: 'put' });
    else form.post(route(`${props.portal}.courses.lessons.store`, c.id), opts);
}
function deleteLesson(l) {
    if (confirm(`Delete lesson "${l.title_en}"?`))
        router.delete(route(`${props.portal}.courses.lessons.destroy`, [c.id, l.id]), { preserveScroll: true });
}
function moveLesson(l, direction) {
    router.post(route(`${props.portal}.courses.lessons.move`, [c.id, l.id]), { direction }, { preserveScroll: true });
}
/* instructors */
const inviteForm = useForm({ email: '', instructor_role: 'co_instructor', revenue_share_percent: 0,
    can_edit: '', can_manage_students: '', can_grade: '', can_view_course_earnings: false });
function invite() {
    inviteForm.post(route(`${props.portal}.courses.instructors.store`, c.id),
        { preserveScroll: true, onSuccess: () => inviteForm.reset() });
}
const instructorDrafts = reactive({});
for (const i of c.instructors ?? [])
    instructorDrafts[i.id] = { instructor_role: i.instructor_role,
        revenue_share_percent: i.revenue_share_percent, can_edit: i.can_edit,
        can_manage_students: i.can_manage_students, can_grade: i.can_grade,
        can_view_course_earnings: i.can_view_course_earnings };
function saveInstructor(i) {
    router.patch(route(`${props.portal}.courses.instructors.update`, [c.id, i.id]),
        instructorDrafts[i.id], { preserveScroll: true });
}
function removeInstructor(i) {
    if (confirm(`Remove ${i.user?.name} from the course team?`))
        router.delete(route(`${props.portal}.courses.instructors.destroy`, [c.id, i.id]), { preserveScroll: true });
}
/* enroll + announcements */
const enrollForm = useForm({ email: '' });
function enroll() {
    enrollForm.post(route(`${props.portal}.courses.enroll-student`, c.id),
        { preserveScroll: true, onSuccess: () => enrollForm.reset() });
}
const announceForm = useForm({ title: '', body: '' });
function announce() {
    announceForm.post(route(`${props.portal}.courses.announcements.store`, c.id),
        { preserveScroll: true, onSuccess: () => announceForm.reset() });
}
function deleteAnnouncement(a) {
    if (confirm('Delete this announcement?'))
        router.delete(route(`${props.portal}.courses.announcements.destroy`, [c.id, a.id]), { preserveScroll: true });
}
const lessonTypes = [
    { value: 'video', label: 'Video lesson' }, { value: 'text', label: 'Text lesson' },
    { value: 'pdf', label: 'PDF lesson' }, { value: 'assignment', label: 'Assignment' },
    { value: 'quiz', label: 'Quiz (exam test)' }, { value: 'live', label: 'Live class' }];
</script>
<template>
    <Head :title="c.title_en" />
    <component :is="Layout">
        <p class="mb-2 text-sm"><Link :href="route(`${portal}.courses.index`)" class="font-semibold text-primary">← Courses</Link></p>
        <PageHeader :title="c.title_en" :subtitle="c.description_en">
            <template #actions>
                <AppButton v-if="canEdit" variant="outline" :href="route(`${portal}.courses.edit`, c.id)">Edit course</AppButton>
                <AppButton variant="outline" :href="route(`${portal}.courses.students`, c.id)">Students</AppButton>
            </template>
        </PageHeader>
        <div class="mb-5 flex flex-wrap gap-2">
            <AppBadge class="capitalize">{{ c.status.replaceAll('_',' ') }}</AppBadge>
            <AppBadge variant="neutral" class="capitalize">{{ c.owner_type }} course</AppBadge>
            <AppBadge variant="neutral">{{ c.access_type === 'free' ? 'Free' : `${c.currency} ${c.price}` }}</AppBadge>
            <AppBadge variant="neutral">{{ enrollmentsCount }} enrollments</AppBadge>
            <AppBadge variant="neutral">Instructor shares {{ shareTotal }}%</AppBadge>
            <AppBadge v-if="myInstructor" variant="neutral" class="capitalize">
                You: {{ myInstructor.instructor_role.replaceAll('_',' ') }}</AppBadge>
        </div>

        <AppCard class="mb-5">
            <h2 class="mb-3 text-lg">Publication workflow</h2>
            <p class="text-sm">Draft → Submitted → Under Review → Approved → Published.
                Editing a published course keeps it published for enrolled students.</p>
            <ul v-if="readinessProblems.length" class="mt-3 list-disc rounded-xl bg-surface px-6 py-3 text-sm">
                <li v-for="(problem, i) in readinessProblems" :key="i">{{ problem }}</li>
            </ul>
            <div class="mt-4 grid gap-3 md:grid-cols-[1fr_auto] md:items-end">
                <AppTextarea v-model="workflowComment" label="Review comment (required to reject / request changes)" />
                <div class="flex flex-wrap gap-2">
                    <AppButton v-if="canEdit && ['draft','rejected','changes_requested'].includes(c.status)"
                        size="sm" @click="workflow('submit')">Submit for review</AppButton>
                    <AppButton v-if="canReview && c.status === 'submitted'" size="sm" variant="outline"
                        @click="workflow('start_review')">Start review</AppButton>
                    <AppButton v-if="canReview && ['submitted','under_review'].includes(c.status)" size="sm"
                        @click="workflow('approve')">Approve</AppButton>
                    <AppButton v-if="canPublish && c.status === 'approved'" size="sm" @click="workflow('publish')">Publish</AppButton>
                    <AppButton v-if="canReview && ['submitted','under_review','approved'].includes(c.status)"
                        size="sm" variant="outline" @click="workflow('request_changes')">Request changes</AppButton>
                    <AppButton v-if="canReview && ['submitted','under_review'].includes(c.status)"
                        size="sm" variant="outline" @click="workflow('reject')">Reject</AppButton>
                    <AppButton v-if="c.status === 'published' && (canEdit || canPublish)"
                        size="sm" variant="outline" @click="workflow('unpublish')">Unpublish</AppButton>
                    <AppButton v-if="c.status !== 'archived' && (canEdit || canPublish)"
                        size="sm" variant="outline" @click="workflow('archive')">Archive</AppButton>
                </div>
            </div>
            <ul v-if="c.review_comments.length" class="mt-4 space-y-2">
                <li v-for="rc in c.review_comments" :key="rc.id" class="rounded-xl bg-surface px-4 py-3 text-sm">
                    <span class="font-semibold capitalize text-heading">{{ rc.action.replaceAll('_',' ') }}</span>
                    <span v-if="rc.user"> · {{ rc.user.name }}</span>
                    <span class="block">{{ rc.comment }}</span>
                </li>
            </ul>
        </AppCard>

        <div class="grid gap-5 lg:grid-cols-[1fr_380px]">
            <div class="space-y-5">
                <AppCard>
                    <h2 class="mb-4 text-lg">Curriculum</h2>
                    <AppEmptyState v-if="!sections.length && !unsectioned.length" title="No curriculum yet"
                        description="Add a section, then lessons of any type." />
                    <div v-for="s in sections" :key="s.id" class="mb-5 rounded-2xl border border-line p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-semibold text-heading">{{ s.title_en }}
                                <span v-if="!s.is_published" class="text-sm font-normal">(hidden)</span></p>
                            <div v-if="canEdit" class="flex gap-1.5">
                                <AppButton size="sm" variant="outline" @click="moveSection(s, 'up')">↑</AppButton>
                                <AppButton size="sm" variant="outline" @click="moveSection(s, 'down')">↓</AppButton>
                                <AppButton size="sm" variant="outline" @click="editSection(s)">Edit</AppButton>
                                <AppButton size="sm" variant="outline" @click="deleteSection(s)">Delete</AppButton>
                            </div>
                        </div>
                        <ul class="mt-3 divide-y divide-line">
                            <li v-for="l in s.lessons" :key="l.id" class="flex flex-wrap items-center gap-2 py-2.5">
                                <AppBadge variant="neutral" class="capitalize">{{ l.lesson_type }}</AppBadge>
                                <span class="min-w-0 flex-1 truncate font-medium text-heading">{{ l.title_en }}</span>
                                <AppBadge v-if="l.is_free_preview" variant="neutral">Preview</AppBadge>
                                <AppBadge class="capitalize">{{ l.status }}</AppBadge>
                                <template v-if="canEdit">
                                    <AppButton size="sm" variant="outline" @click="moveLesson(l, 'up')">↑</AppButton>
                                    <AppButton size="sm" variant="outline" @click="moveLesson(l, 'down')">↓</AppButton>
                                    <AppButton size="sm" variant="outline" @click="startEdit(l)">Edit</AppButton>
                                    <AppButton size="sm" variant="outline" @click="deleteLesson(l)">Delete</AppButton>
                                </template>
                            </li>
                            <li v-if="!s.lessons.length" class="py-2.5 text-sm">No lessons in this section.</li>
                        </ul>
                    </div>
                    <div v-if="unsectioned.length">
                        <p class="mb-2 font-semibold text-heading">Lessons without a section</p>
                        <ul class="divide-y divide-line">
                            <li v-for="l in unsectioned" :key="l.id" class="flex flex-wrap items-center gap-2 py-2.5">
                                <AppBadge variant="neutral" class="capitalize">{{ l.lesson_type }}</AppBadge>
                                <span class="min-w-0 flex-1 truncate font-medium text-heading">{{ l.title_en }}</span>
                                <AppBadge class="capitalize">{{ l.status }}</AppBadge>
                                <template v-if="canEdit">
                                    <AppButton size="sm" variant="outline" @click="startEdit(l)">Edit</AppButton>
                                    <AppButton size="sm" variant="outline" @click="deleteLesson(l)">Delete</AppButton>
                                </template>
                            </li>
                        </ul>
                    </div>
                </AppCard>

                <AppCard>
                    <h2 class="mb-4 text-lg">Course team</h2>
                    <ul class="space-y-4">
                        <li v-for="i in c.instructors" :key="i.id" class="rounded-2xl border border-line p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="font-semibold text-heading">{{ i.user?.name }}
                                    <span class="block text-sm font-normal">{{ i.user?.email }}</span></p>
                                <div class="flex gap-1.5">
                                    <AppBadge class="capitalize">{{ i.instructor_role.replaceAll('_',' ') }}</AppBadge>
                                    <AppBadge variant="neutral" class="capitalize">{{ i.status }}</AppBadge>
                                </div>
                            </div>
                            <template v-if="canManageInstructors && i.instructor_role !== 'owner'">
                                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                    <AppSelect v-model="instructorDrafts[i.id].instructor_role" label="Role"
                                        :options="[{value:'co_instructor',label:'Co-instructor'},{value:'assistant',label:'Assistant'}]" />
                                    <AppInput v-model="instructorDrafts[i.id].revenue_share_percent" type="number" step="any"
                                        label="Revenue share % (of teacher pool)" />
                                </div>
                                <div class="mt-3 flex flex-wrap gap-4 text-sm font-medium text-heading">
                                    <label class="flex items-center gap-2"><input v-model="instructorDrafts[i.id].can_edit" type="checkbox" class="h-5 w-5" /> Edit</label>
                                    <label class="flex items-center gap-2"><input v-model="instructorDrafts[i.id].can_manage_students" type="checkbox" class="h-5 w-5" /> Manage students</label>
                                    <label class="flex items-center gap-2"><input v-model="instructorDrafts[i.id].can_grade" type="checkbox" class="h-5 w-5" /> Grade</label>
                                    <label class="flex items-center gap-2"><input v-model="instructorDrafts[i.id].can_view_course_earnings" type="checkbox" class="h-5 w-5" /> View course earnings</label>
                                </div>
                                <div class="mt-3 flex gap-2">
                                    <AppButton size="sm" @click="saveInstructor(i)">Save</AppButton>
                                    <AppButton size="sm" variant="outline" @click="removeInstructor(i)">Remove</AppButton>
                                </div>
                            </template>
                            <p v-else class="mt-2 text-sm">Share {{ i.revenue_share_percent }}%
                                · edit {{ i.can_edit ? 'yes' : 'no' }} · grade {{ i.can_grade ? 'yes' : 'no' }}</p>
                        </li>
                    </ul>
                    <form v-if="canManageInstructors" class="mt-5 space-y-4 border-t border-line pt-5" @submit.prevent="invite">
                        <h3 class="text-base">Invite instructor</h3>
                        <AppInput v-model="inviteForm.email" type="email" label="Verified teacher email" required :error="inviteForm.errors.email" />
                        <div class="grid gap-3 sm:grid-cols-2">
                            <AppSelect v-model="inviteForm.instructor_role" label="Role"
                                :options="[{value:'co_instructor',label:'Co-instructor'},{value:'assistant',label:'Assistant'}]" />
                            <AppInput v-model="inviteForm.revenue_share_percent" type="number" step="any" label="Revenue share %" />
                        </div>
                        <p class="text-sm">Assistants can grade and manage students by default, without edit or earnings access.</p>
                        <AppButton type="submit" size="sm" :loading="inviteForm.processing">Send invitation</AppButton>
                    </form>
                </AppCard>

                <AppCard>
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-lg">Assignments & live classes</h2>
                        <div class="flex gap-2">
                            <AppButton size="sm" variant="outline" :href="route(`${portal}.assignments.index`)">Assignments</AppButton>
                            <AppButton size="sm" variant="outline" :href="route(`${portal}.live-classes.index`)">Live classes</AppButton>
                        </div>
                    </div>
                    <ul class="divide-y divide-line text-sm">
                        <li v-for="a in c.assignments" :key="'a'+a.id" class="flex justify-between gap-2 py-2">
                            <span>{{ a.title_en }}</span><AppBadge class="capitalize">{{ a.status }}</AppBadge></li>
                        <li v-for="lc in c.live_classes" :key="'l'+lc.id" class="flex justify-between gap-2 py-2">
                            <span>{{ lc.title_en }} · {{ new Date(lc.starts_at).toLocaleString() }}</span>
                            <AppBadge class="capitalize">{{ lc.status }}</AppBadge></li>
                        <li v-if="!c.assignments.length && !c.live_classes.length" class="py-2">
                            No assignments or live classes for this course yet.</li>
                    </ul>
                </AppCard>

                <AppCard>
                    <h2 class="mb-4 text-lg">Announcements</h2>
                    <ul class="space-y-3">
                        <li v-for="a in c.announcements" :key="a.id" class="rounded-xl bg-surface px-4 py-3">
                            <p class="font-semibold text-heading">{{ a.title }}</p>
                            <p class="whitespace-pre-line text-sm">{{ a.body }}</p>
                            <p class="mt-1 text-[13px]">{{ a.author?.name }} · {{ new Date(a.published_at).toLocaleString() }}</p>
                            <AppButton v-if="canEdit" class="mt-2" size="sm" variant="outline"
                                @click="deleteAnnouncement(a)">Delete</AppButton>
                        </li>
                        <li v-if="!c.announcements.length" class="text-sm">No announcements yet.</li>
                    </ul>
                    <form v-if="canEdit" class="mt-5 space-y-4 border-t border-line pt-5" @submit.prevent="announce">
                        <AppInput v-model="announceForm.title" label="Announcement title" required :error="announceForm.errors.title" />
                        <AppTextarea v-model="announceForm.body" label="Message to enrolled students" required :error="announceForm.errors.body" />
                        <AppButton type="submit" size="sm" :loading="announceForm.processing">Post announcement</AppButton>
                    </form>
                </AppCard>
            </div>

            <div class="space-y-5">
                <AppCard v-if="canEdit" class="h-fit">
                    <h2 class="mb-4 text-lg">{{ editingSection ? 'Edit section' : 'Add section' }}</h2>
                    <form class="space-y-4" @submit.prevent="submitSection">
                        <AppInput v-model="sectionForm.title_en" label="Title (English)" required :error="sectionForm.errors.title_en" />
                        <AppInput v-model="sectionForm.title_ne" label="Title (Nepali)" required :error="sectionForm.errors.title_ne" />
                        <AppTextarea v-model="sectionForm.description_en" label="Description (English)" />
                        <label class="flex items-center gap-2 text-sm font-medium text-heading">
                            <input v-model="sectionForm.is_published" type="checkbox" class="h-5 w-5" /> Published</label>
                        <div class="flex gap-2">
                            <AppButton type="submit" size="sm" :loading="sectionForm.processing">{{ editingSection ? 'Save' : 'Add section' }}</AppButton>
                            <AppButton v-if="editingSection" type="button" size="sm" variant="outline"
                                @click="editingSection = null; sectionForm.reset()">Cancel</AppButton>
                        </div>
                    </form>
                </AppCard>

                <AppCard v-if="canEdit" class="h-fit">
                    <h2 class="mb-4 text-lg">{{ editingId ? 'Edit lesson' : 'Add lesson' }}</h2>
                    <form class="space-y-4" @submit.prevent="submitLesson">
                        <AppSelect v-model="form.lesson_type" label="Lesson type" :options="lessonTypes" />
                        <AppSelect v-model="form.course_section_id" label="Section"
                            :options="[{value:'',label:'No section'}, ...sections.map(s => ({ value: s.id, label: s.title_en }))]" />
                        <AppInput v-model="form.title_en" label="Title (English)" required :error="form.errors.title_en" />
                        <AppInput v-model="form.title_ne" label="Title (Nepali)" />
                        <AppTextarea v-model="form.description_en" label="Description (English)" />
                        <AppInput v-if="form.lesson_type === 'video'" v-model="form.video_url"
                            label="Video URL (YouTube/Vimeo)" :error="form.errors.video_url" />
                        <template v-if="form.lesson_type === 'text'">
                            <AppTextarea v-model="form.content_en" label="Content (English)" />
                            <AppTextarea v-model="form.content_ne" label="Content (Nepali)" />
                        </template>
                        <div v-if="form.lesson_type === 'pdf'">
                            <label class="mb-1.5 block text-sm font-medium text-heading">PDF file (private)</label>
                            <input type="file" accept="application/pdf" class="w-full text-sm"
                                @input="form.file = $event.target.files[0]" />
                            <p v-if="form.errors.file" class="mt-1 text-sm text-red-600">{{ form.errors.file }}</p>
                        </div>
                        <AppSelect v-if="form.lesson_type === 'assignment'" v-model="form.assignment_id" label="Assignment"
                            :options="c.assignments.map(a => ({ value: a.id, label: a.title_en }))"
                            :error="form.errors.assignment_id" />
                        <AppSelect v-if="form.lesson_type === 'quiz'" v-model="form.exam_test_id" label="Published exam test"
                            :options="(tests).map(t => ({ value: t.id, label: t.title_en }))"
                            :error="form.errors.exam_test_id" />
                        <AppSelect v-if="form.lesson_type === 'live'" v-model="form.live_class_id" label="Live class"
                            :options="c.live_classes.map(lc => ({ value: lc.id, label: lc.title_en }))"
                            :error="form.errors.live_class_id" />
                        <div class="grid grid-cols-2 gap-3">
                            <AppInput v-model="form.duration_minutes" type="number" label="Duration (minutes)" />
                            <AppSelect v-model="form.status" label="Status"
                                :options="[{value:'published',label:'Published'},{value:'draft',label:'Draft'}]" />
                        </div>
                        <label class="flex items-center gap-2 text-sm font-medium text-heading">
                            <input v-model="form.is_free_preview" type="checkbox" class="h-5 w-5" />
                            Free preview (no enrollment needed)</label>
                        <div class="flex gap-2">
                            <AppButton type="submit" size="sm" :loading="form.processing">{{ editingId ? 'Save lesson' : 'Add lesson' }}</AppButton>
                            <AppButton v-if="editingId" type="button" size="sm" variant="outline" @click="cancelEdit">Cancel</AppButton>
                        </div>
                    </form>
                </AppCard>

                <AppCard class="h-fit">
                    <h2 class="mb-3 text-lg">Enroll a student</h2>
                    <form class="space-y-3" @submit.prevent="enroll">
                        <AppInput v-model="enrollForm.email" type="email" label="Student email" required :error="enrollForm.errors.email" />
                        <AppButton type="submit" size="sm" :loading="enrollForm.processing">Enroll student</AppButton>
                    </form>
                    <AppButton class="mt-4" size="sm" variant="outline" :href="route(`${portal}.courses.students`, c.id)">
                        View student progress</AppButton>
                </AppCard>
            </div>
        </div>
    </component>
</template>
