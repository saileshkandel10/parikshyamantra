<script setup>
import { inject, reactive } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppIcon from '@/Components/AppIcon.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
import BookmarkButton from '@/Components/Student/BookmarkButton.vue';
import MaterialCard from '@/Components/Student/MaterialCard.vue';
const props = defineProps({ course: Object, description_ne: String, lessons: Array,
    sections: { type: Array, default: () => [] },
    unsectionedLessons: { type: Array, default: () => [] },
    assignments: { type: Array, default: () => [] },
    liveClasses: { type: Array, default: () => [] },
    announcements: { type: Array, default: () => [] },
    materials: Array, enrolled: Boolean });
const route = inject('route');
function enroll() { router.post(route('student.courses.enroll', props.course.id), {}, { preserveScroll: true }); }
const submissionForms = reactive({});
for (const a of props.assignments)
    submissionForms[a.id] = useForm({ text: a.submission?.text ?? '', file: null });
function submitAssignment(a) {
    submissionForms[a.id].post(route('student.assignments.submit', [props.course.id, a.id]),
        { preserveScroll: true, forceFormData: true });
}
</script>
<template>
    <Head :title="course.title_en" />
    <StudentLayout>
        <PageHeader :title="course.title_en" :subtitle="course.title_ne" />
        <div class="grid gap-5 lg:grid-cols-[1fr_320px]">
            <div class="space-y-5">
                <AppCard>
                    <div class="flex flex-wrap gap-2">
                        <AppBadge class="capitalize">{{ course.level }}</AppBadge>
                        <AppBadge v-if="course.access_type === 'paid'" variant="accent">Paid · {{ course.currency }} {{ course.price }}</AppBadge>
                        <AppBadge v-else>Free</AppBadge>
                        <AppBadge v-if="course.certificate_enabled">Certificate on completion</AppBadge>
                    </div>
                    <p class="mt-3 whitespace-pre-line">{{ course.description_en }}</p>
                    <p v-if="description_ne" class="mt-2 whitespace-pre-line text-sm">{{ description_ne }}</p>
                    <p class="mt-3 text-sm">
                        <span v-if="course.examination">{{ course.examination.name_en }} · </span>
                        {{ course.lessons_count }} lessons
                    </p>
                    <div v-if="course.instructors?.length" class="mt-3">
                        <p class="text-sm font-medium text-heading">Instructors</p>
                        <div class="mt-1.5 flex flex-wrap gap-2">
                            <template v-for="(inst, i) in course.instructors" :key="i">
                                <Link v-if="inst.slug" :href="route('public.teachers.show', inst.slug)">
                                    <AppBadge>{{ inst.name }} · {{ inst.role.replaceAll('_',' ') }}</AppBadge></Link>
                                <AppBadge v-else variant="neutral">{{ inst.name }} · {{ inst.role.replaceAll('_',' ') }}</AppBadge>
                            </template>
                        </div>
                    </div>
                    <div v-if="enrolled" class="mt-4">
                        <div class="flex justify-between text-sm font-medium text-heading">
                            <span>Progress</span><span>{{ course.progress_percent }}%</span>
                        </div>
                        <div class="mt-1 h-2.5 overflow-hidden rounded-full bg-primary-light/50">
                            <div class="h-full bg-primary" :style="{ width: `${course.progress_percent}%` }" />
                        </div>
                    </div>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <AppButton v-if="!enrolled && course.access_type === 'free'" @click="enroll">Enroll free</AppButton>
                        <AppButton v-else-if="!enrolled" variant="accent"
                            @click="router.post(route('student.cart.add'), { type: 'course', id: course.id })">
                            Add to cart — {{ course.currency }} {{ course.price }}</AppButton>
                        <AppButton v-else-if="course.next_lesson" :href="route('student.lessons.show', [course.id, course.next_lesson.id])">Continue learning</AppButton>
                        <BookmarkButton type="course" :id="course.id" :bookmarked="course.bookmarked" />
                    </div>
                </AppCard>

                <section v-if="announcements.length">
                    <h2 class="mb-3 text-xl">Announcements</h2>
                    <div class="space-y-3">
                        <AppCard v-for="a in announcements" :key="a.id">
                            <p class="font-semibold text-heading">{{ a.title }}</p>
                            <p class="mt-1 whitespace-pre-line text-sm">{{ a.body }}</p>
                            <p class="mt-2 text-[13px]">{{ a.author?.name }} · {{ new Date(a.published_at).toLocaleString() }}</p>
                        </AppCard>
                    </div>
                </section>

                <section>
                    <h2 class="mb-3 text-xl">Curriculum</h2>
                    <AppEmptyState v-if="!lessons.length" title="No lessons yet" description="Lessons will appear here when published." />
                    <div v-else class="space-y-4">
                        <AppCard v-for="s in sections" :key="s.id" class="!p-0 overflow-hidden">
                            <h3 class="border-b border-line px-4 py-3">{{ s.title_en }}</h3>
                            <ul class="divide-y divide-line">
                                <li v-for="l in s.lessons" :key="l.id" class="flex items-center gap-3 px-4 py-3">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-bold"
                                        :class="l.status === 'completed' ? 'bg-primary text-white' : 'bg-primary-light/50 text-primary-dark'">
                                        <AppIcon v-if="l.status === 'completed'" name="check" class="h-4 w-4" /><AppIcon v-else name="circle" class="h-2.5 w-2.5 opacity-50" /></span>
                                    <div class="min-w-0 flex-1">
                                        <Link v-if="l.accessible" :href="route('student.lessons.show', [course.id, l.id])"
                                            class="block truncate font-medium text-heading hover:text-primary">{{ l.title_en }}</Link>
                                        <span v-else class="block truncate font-medium text-heading">{{ l.title_en }}</span>
                                        <span class="text-[13px] capitalize">{{ l.lesson_type }}<span v-if="l.duration_minutes"> · {{ l.duration_minutes }} min</span></span>
                                    </div>
                                    <AppBadge v-if="l.is_free_preview && !enrolled" variant="neutral">Free preview</AppBadge>
                                    <AppBadge v-else-if="!l.accessible" variant="neutral">Locked</AppBadge>
                                </li>
                                <li v-if="!s.lessons.length" class="px-4 py-3 text-sm">No lessons in this section yet.</li>
                            </ul>
                        </AppCard>
                        <AppCard v-if="unsectionedLessons.length" class="!p-0 overflow-hidden">
                            <h3 v-if="sections.length" class="border-b border-line px-4 py-3">More lessons</h3>
                            <ul class="divide-y divide-line">
                                <li v-for="l in unsectionedLessons" :key="l.id" class="flex items-center gap-3 px-4 py-3">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-bold"
                                        :class="l.status === 'completed' ? 'bg-primary text-white' : 'bg-primary-light/50 text-primary-dark'">
                                        <AppIcon v-if="l.status === 'completed'" name="check" class="h-4 w-4" /><AppIcon v-else name="circle" class="h-2.5 w-2.5 opacity-50" /></span>
                                    <div class="min-w-0 flex-1">
                                        <Link v-if="l.accessible" :href="route('student.lessons.show', [course.id, l.id])"
                                            class="block truncate font-medium text-heading hover:text-primary">{{ l.title_en }}</Link>
                                        <span v-else class="block truncate font-medium text-heading">{{ l.title_en }}</span>
                                        <span class="text-[13px] capitalize">{{ l.lesson_type }}<span v-if="l.duration_minutes"> · {{ l.duration_minutes }} min</span></span>
                                    </div>
                                    <AppBadge v-if="l.is_free_preview && !enrolled" variant="neutral">Free preview</AppBadge>
                                    <AppBadge v-else-if="!l.accessible" variant="neutral">Locked</AppBadge>
                                </li>
                            </ul>
                        </AppCard>
                    </div>
                </section>

                <section v-if="assignments.length">
                    <h2 class="mb-3 text-xl">Assignments</h2>
                    <div class="space-y-4">
                        <AppCard v-for="a in assignments" :key="a.id">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p class="font-semibold text-heading">{{ a.title_en }}</p>
                                    <p class="text-sm">Max {{ a.max_marks }} marks
                                        <span v-if="a.due_at"> · due {{ new Date(a.due_at).toLocaleString() }}</span></p>
                                </div>
                                <AppBadge v-if="a.submission" class="capitalize">{{ a.submission.status }}</AppBadge>
                            </div>
                            <p v-if="a.instructions_en" class="mt-2 whitespace-pre-line text-sm">{{ a.instructions_en }}</p>
                            <p v-if="a.instructions_ne" class="mt-1 whitespace-pre-line text-sm">{{ a.instructions_ne }}</p>
                            <div v-if="a.submission?.status === 'graded'" class="mt-3 rounded-xl bg-surface px-4 py-3 text-sm">
                                <p class="font-semibold text-heading">Marks: {{ a.submission.marks }} / {{ a.max_marks }}</p>
                                <p v-if="a.submission.feedback" class="mt-1 whitespace-pre-line">{{ a.submission.feedback }}</p>
                            </div>
                            <form v-else class="mt-4 space-y-3" @submit.prevent="submitAssignment(a)">
                                <AppTextarea v-if="a.allow_text" v-model="submissionForms[a.id].text" label="Your answer" />
                                <div v-if="a.allow_file">
                                    <label class="mb-1.5 block text-sm font-medium text-heading">Upload file</label>
                                    <input type="file" class="w-full text-sm"
                                        @input="submissionForms[a.id].file = $event.target.files[0]" />
                                </div>
                                <p v-if="submissionForms[a.id].errors.text || submissionForms[a.id].errors.file"
                                    class="text-sm text-red-600">
                                    {{ submissionForms[a.id].errors.text || submissionForms[a.id].errors.file }}</p>
                                <AppButton type="submit" size="sm" :loading="submissionForms[a.id].processing">
                                    {{ a.submission ? 'Resubmit' : 'Submit' }}</AppButton>
                            </form>
                        </AppCard>
                    </div>
                </section>

                <section v-if="liveClasses.length">
                    <h2 class="mb-3 text-xl">Live classes</h2>
                    <div class="space-y-4">
                        <AppCard v-for="lc in liveClasses" :key="lc.id">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p class="font-semibold text-heading">{{ lc.title_en }}</p>
                                    <p class="text-sm">{{ new Date(lc.starts_at).toLocaleString() }} – {{ new Date(lc.ends_at).toLocaleString() }}
                                        <span v-if="lc.host"> · {{ lc.host.name }}</span></p>
                                </div>
                                <AppBadge class="capitalize">{{ lc.status }}</AppBadge>
                            </div>
                            <p v-if="lc.description_en" class="mt-2 text-sm">{{ lc.description_en }}</p>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <a v-if="lc.join_open" :href="route('student.live-classes.join', lc.id)"
                                    class="inline-flex min-h-[40px] items-center rounded-xl bg-primary px-4 text-sm font-semibold text-white hover:bg-primary-dark">
                                    Join live class</a>
                                <AppButton v-else-if="['scheduled','live'].includes(lc.status)" size="sm" variant="outline" disabled>
                                    Join opens 15 minutes before start</AppButton>
                                <a v-if="lc.has_recording" :href="route('student.live-classes.recording', lc.id)"
                                    class="inline-flex min-h-[40px] items-center rounded-xl border border-line bg-white px-4 text-sm font-semibold text-heading hover:border-primary hover:text-primary">
                                    Watch recording</a>
                            </div>
                        </AppCard>
                    </div>
                </section>
            </div>

            <aside>
                <h2 class="mb-3 text-xl">Study materials</h2>
                <AppEmptyState v-if="!materials.length" title="No materials" description="Course materials will appear here." />
                <div v-else class="space-y-4">
                    <MaterialCard v-for="m in materials" :key="m.id" :material="m" />
                </div>
            </aside>
        </div>
    </StudentLayout>
</template>
