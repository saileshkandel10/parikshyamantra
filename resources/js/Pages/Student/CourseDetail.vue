<script setup>
import { inject } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import BookmarkButton from '@/Components/Student/BookmarkButton.vue';
import MaterialCard from '@/Components/Student/MaterialCard.vue';
const props = defineProps({ course: Object, description_ne: String, lessons: Array, materials: Array, enrolled: Boolean });
const route = inject('route');
function enroll() { router.post(route('student.courses.enroll', props.course.id), {}, { preserveScroll: true }); }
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
                        <span v-if="course.teacher"> · by {{ course.teacher.name }}</span>
                    </p>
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
                        <AppButton v-else-if="!enrolled" variant="outline" disabled>Paid course — payments coming soon</AppButton>
                        <AppButton v-else-if="course.next_lesson" :href="route('student.lessons.show', [course.id, course.next_lesson.id])">Continue learning</AppButton>
                        <BookmarkButton type="course" :id="course.id" :bookmarked="course.bookmarked" />
                    </div>
                </AppCard>

                <section>
                    <h2 class="mb-3 text-xl">Lessons</h2>
                    <AppEmptyState v-if="!lessons.length" title="No lessons yet" description="Lessons will appear here when published." />
                    <AppCard v-else class="!p-0 overflow-hidden">
                        <ul class="divide-y divide-line">
                            <li v-for="(l, i) in lessons" :key="l.id" class="flex items-center gap-3 px-4 py-3">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-bold"
                                    :class="l.status === 'completed' ? 'bg-primary text-white' : 'bg-primary-light/50 text-primary-dark'">
                                    {{ l.status === 'completed' ? '✓' : i + 1 }}
                                </span>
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
