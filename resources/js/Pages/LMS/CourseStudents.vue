<script setup>
import { inject } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
const props = defineProps({ portal: String, course: Object, students: Object, canManageStudents: Boolean });
const route = inject('route');
const Layout = props.portal === 'admin' ? AdminLayout : TeacherLayout;
function remove(s) {
    if (confirm(`Remove ${s.user?.name} from this course? Enrollment will be cancelled.`))
        router.delete(route(`${props.portal}.courses.students.destroy`, [props.course.id, s.id]),
            { preserveScroll: true });
}
</script>
<template>
    <Head title="Course students" />
    <component :is="Layout">
        <p class="mb-2 text-sm"><Link :href="route(`${portal}.courses.show`, course.id)" class="font-semibold text-primary">← {{ course.title_en }}</Link></p>
        <PageHeader title="Students" :subtitle="course.title_en" />
        <AppEmptyState v-if="!students.data.length" title="No students enrolled yet" />
        <AppCard v-else class="!p-0 overflow-hidden">
            <ul class="divide-y divide-line">
                <li v-for="s in students.data" :key="s.id" class="px-4 py-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="font-semibold text-heading">{{ s.user?.name }}</p>
                            <p class="text-sm">{{ s.user?.email }} · enrolled {{ new Date(s.enrolled_at).toLocaleDateString() }}</p>
                        </div>
                        <AppBadge class="capitalize">{{ s.status }}</AppBadge>
                    </div>
                    <div class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                        <p><span class="block text-[13px]">Progress</span><span class="font-semibold text-heading">{{ s.progress_percent }}%</span></p>
                        <p><span class="block text-[13px]">Lessons</span><span class="font-semibold text-heading">{{ s.lessons_completed }}/{{ s.lessons_total }}</span></p>
                        <p><span class="block text-[13px]">Assignment average</span><span class="font-semibold text-heading">{{ s.assignment_average ?? '—' }}</span></p>
                        <p><span class="block text-[13px]">Quiz attempts</span><span class="font-semibold text-heading">{{ s.quiz_attempts }}</span></p>
                    </div>
                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-surface">
                        <div class="h-full bg-primary" :style="{ width: s.progress_percent + '%' }" />
                    </div>
                    <p v-if="s.last_activity_at" class="mt-2 text-[13px]">
                        Last activity {{ new Date(s.last_activity_at).toLocaleString() }}</p>
                    <AppButton v-if="canManageStudents && s.status !== 'cancelled'" class="mt-3" size="sm"
                        variant="outline" @click="remove(s)">Remove enrollment</AppButton>
                </li>
            </ul>
        </AppCard>
        <AppPagination :links="students.links" class="mt-5" />
    </component>
</template>
