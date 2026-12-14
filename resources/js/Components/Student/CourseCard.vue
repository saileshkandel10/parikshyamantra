<script setup>
import { inject } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import BookmarkButton from '@/Components/Student/BookmarkButton.vue';
const props = defineProps({ course: Object });
const route = inject('route');
function enroll() { router.post(route('student.courses.enroll', props.course.id), {}, { preserveScroll: true }); }
</script>
<template>
    <AppCard>
        <div class="flex flex-wrap items-center gap-2">
            <AppBadge class="capitalize">{{ course.level }}</AppBadge>
            <AppBadge v-if="course.access_type === 'paid'" variant="accent">Paid · {{ course.currency }} {{ course.price }}</AppBadge>
            <AppBadge v-else>Free</AppBadge>
            <AppBadge v-if="course.enrollment_status === 'completed'">Completed</AppBadge>
        </div>
        <Link :href="route('student.courses.show', course.id)" class="mt-2 block text-lg font-semibold text-heading hover:text-primary">{{ course.title_en }}</Link>
        <p class="text-sm">{{ course.title_ne }}</p>
        <p v-if="course.reason" class="mt-1 text-[13px] font-medium text-primary">{{ course.reason }}</p>
        <p class="mt-2 line-clamp-2 text-sm">{{ course.description_en }}</p>
        <p class="mt-2 text-sm">
            <span v-if="course.examination">{{ course.examination.name_en }} · </span>
            {{ course.lessons_count }} lessons<template v-if="course.teacher"> · {{ course.teacher.name }}</template>
        </p>
        <div v-if="course.enrollment_status" class="mt-3">
            <div class="flex justify-between text-[13px] font-medium text-heading">
                <span>{{ course.completed_lessons }}/{{ course.lessons_count }} lessons</span>
                <span>{{ course.progress_percent }}%</span>
            </div>
            <div class="mt-1 h-2 overflow-hidden rounded-full bg-primary-light/50">
                <div class="h-full rounded-full bg-primary transition-all" :style="{ width: `${course.progress_percent}%` }" />
            </div>
        </div>
        <div class="mt-3 flex flex-wrap gap-2">
            <AppButton v-if="course.enrollment_status && course.next_lesson" size="sm"
                :href="route('student.lessons.show', [course.id, course.next_lesson.id])">Continue learning</AppButton>
            <AppButton v-else-if="course.enrollment_status" size="sm" :href="route('student.courses.show', course.id)">View course</AppButton>
            <AppButton v-else-if="course.access_type === 'free'" size="sm" @click="enroll">Enroll free</AppButton>
            <AppButton v-else size="sm" variant="outline" :href="route('student.courses.show', course.id)">Paid — locked</AppButton>
            <BookmarkButton type="course" :id="course.id" :bookmarked="course.bookmarked" />
        </div>
    </AppCard>
</template>
