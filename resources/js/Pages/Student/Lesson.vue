<script setup>
import { inject } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppIcon from '@/Components/AppIcon.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import MaterialCard from '@/Components/Student/MaterialCard.vue';
const props = defineProps({ course: Object, lesson: Object, lessons: Array, previousId: Number, nextId: Number, enrolled: Boolean, materials: Array });
const route = inject('route');
function complete() {
    router.post(route('student.lessons.complete', [props.course.id, props.lesson.id]), {}, { preserveScroll: true });
}
</script>
<template>
    <Head :title="lesson.title_en" />
    <StudentLayout>
        <p class="mb-2 text-sm">
            <Link :href="route('student.courses.show', course.id)" class="font-semibold text-primary">← {{ course.title_en }}</Link>
        </p>
        <PageHeader :title="lesson.title_en" :subtitle="lesson.title_ne" />
        <div class="grid gap-5 lg:grid-cols-[1fr_300px]">
            <div class="space-y-5">
                <AppCard class="!p-0 overflow-hidden">
                    <div v-if="lesson.embed_url" class="aspect-video w-full bg-heading">
                        <iframe :src="lesson.embed_url" class="h-full w-full" title="Video lesson"
                            allow="accelerometer; autoplay; encrypted-media; picture-in-picture" allowfullscreen loading="lazy" />
                    </div>
                    <div v-else-if="lesson.lesson_type === 'video'" class="p-6">
                        <p class="text-sm">This video cannot be embedded here.</p>
                        <AppButton v-if="lesson.video_url" class="mt-3" variant="outline" :href="lesson.video_url">Open video</AppButton>
                    </div>
                    <div class="p-5">
                        <div class="flex flex-wrap gap-2">
                            <AppBadge class="capitalize">{{ lesson.lesson_type }}</AppBadge>
                            <AppBadge v-if="lesson.duration_minutes" variant="neutral">{{ lesson.duration_minutes }} min</AppBadge>
                            <AppBadge v-if="lesson.status === 'completed'">Completed</AppBadge>
                        </div>
                        <p v-if="lesson.description_en" class="mt-3 whitespace-pre-line">{{ lesson.description_en }}</p>
                        <p v-if="lesson.description_ne" class="mt-2 whitespace-pre-line text-sm">{{ lesson.description_ne }}</p>
                        <div v-if="lesson.content_en || lesson.body_en" class="mt-4 whitespace-pre-line">{{ lesson.content_en || lesson.body_en }}</div>
                        <div v-if="lesson.content_ne || lesson.body_ne" class="mt-3 whitespace-pre-line text-sm">{{ lesson.content_ne || lesson.body_ne }}</div>
                        <div v-if="lesson.lesson_type === 'pdf' && lesson.has_file" class="mt-4">
                            <a :href="route('student.lessons.file', [course.id, lesson.id])"
                                class="inline-flex min-h-[44px] items-center rounded-xl bg-primary px-5 text-[15px] font-semibold text-white hover:bg-primary-dark">
                                Download PDF lesson</a>
                        </div>
                        <div v-if="lesson.lesson_type === 'quiz' && lesson.exam_test_id" class="mt-4">
                            <AppButton :href="route('student.tests.show', lesson.exam_test_id)">
                                {{ lesson.status === 'completed' ? 'View quiz / retake' : 'Start quiz' }}</AppButton>
                            <p class="mt-2 text-sm">This lesson completes when you submit the quiz attempt.</p>
                        </div>
                        <div v-if="lesson.lesson_type === 'assignment'" class="mt-4">
                            <AppButton variant="outline" :href="route('student.courses.show', course.id)">
                                Submit from the course page</AppButton>
                        </div>
                        <div v-if="lesson.lesson_type === 'live' && lesson.live_class_id" class="mt-4 flex flex-wrap gap-2">
                            <a :href="route('student.live-classes.join', lesson.live_class_id)"
                                class="inline-flex min-h-[44px] items-center rounded-xl bg-primary px-5 text-[15px] font-semibold text-white hover:bg-primary-dark">
                                Join live class</a>
                            <a :href="route('student.live-classes.recording', lesson.live_class_id)"
                                class="inline-flex min-h-[44px] items-center rounded-xl border border-line bg-white px-5 text-[15px] font-semibold text-heading hover:border-primary hover:text-primary">
                                Recording</a>
                        </div>
                        <div class="mt-5 flex flex-wrap gap-2">
                            <AppButton v-if="enrolled && lesson.status !== 'completed'" @click="complete">Mark complete</AppButton>
                            <AppButton v-else-if="enrolled" variant="outline" disabled><AppIcon name="check-circle" class="mr-1.5 inline h-4 w-4 align-[-2px]" />Completed</AppButton>
                            <AppButton v-if="previousId" variant="outline" :href="route('student.lessons.show', [course.id, previousId])">← Previous</AppButton>
                            <AppButton v-if="nextId" variant="outline" :href="route('student.lessons.show', [course.id, nextId])">Next →</AppButton>
                        </div>
                    </div>
                </AppCard>
                <section v-if="materials.length">
                    <h2 class="mb-3 text-xl">Course materials</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <MaterialCard v-for="m in materials" :key="m.id" :material="m" />
                    </div>
                </section>
            </div>
            <aside>
                <AppCard class="!p-0 overflow-hidden">
                    <h3 class="border-b border-line px-4 py-3">Lessons</h3>
                    <ul class="divide-y divide-line">
                        <li v-for="l in lessons" :key="l.id">
                            <Link :href="route('student.lessons.show', [course.id, l.id])"
                                class="flex min-h-[48px] items-center gap-2.5 px-4 py-2.5 text-sm font-medium"
                                :class="l.id === lesson.id ? 'bg-primary-light/40 text-primary-dark' : 'text-heading hover:bg-surface'">
                                <AppIcon :name="l.status === 'completed' ? 'check-circle' : 'circle'" class="h-4 w-4 shrink-0" />
                                <span class="min-w-0 flex-1 truncate">{{ l.title_en }}</span>
                            </Link>
                        </li>
                    </ul>
                </AppCard>
            </aside>
        </div>
    </StudentLayout>
</template>
