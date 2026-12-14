<script setup>
import { computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import Seo from '@/Components/Seo.vue';
import CourseCard from '@/Components/Home/CourseCard.vue';
import CategoryIcon from '@/Components/Home/CategoryIcon.vue';
import SectionHeading from '@/Components/Home/SectionHeading.vue';

const props = defineProps({
    course: { type: Object, required: true },
    sections: { type: Array, default: () => [] },
    unsectionedLessons: { type: Array, default: () => [] },
    enrolled: { type: Boolean, default: false },
    related: { type: Array, default: () => [] },
    seo: { type: Object, default: () => ({}) },
});
const page = usePage();
const authUser = computed(() => page.props.auth?.user);
const isStudent = computed(() => (authUser.value?.roles || []).includes('Student'));
const money = (v) => 'NPR ' + Number(v || 0).toLocaleString('en-IN');
const duration = computed(() => {
    const m = props.course.duration_minutes || 0;
    return m >= 60 ? `${Math.floor(m / 60)}h ${m % 60 ? (m % 60) + 'm' : ''}`.trim() : (m ? `${m}m` : null);
});
const initials = computed(() => (props.course.title_en || 'PM').split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase());

function enrollFree() { router.post(`/student/courses/${props.course.id}/enroll`); }
function addToCart() { router.post('/student/cart/add', { type: 'course', id: props.course.id }); }
</script>
<template>
    <Seo :seo="seo" />
    <PublicLayout>
        <section class="bg-navy">
            <div class="mx-auto grid w-full max-w-7xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-[1.6fr_1fr] lg:px-8">
                <div>
                    <nav aria-label="Breadcrumb" class="text-sm font-medium text-primary-light">
                        <Link href="/courses" class="hover:text-white">All Courses</Link>
                        <span aria-hidden="true"> / </span>
                        <span v-if="course.category">{{ course.category.name_en }}</span>
                    </nav>
                    <h1 class="mt-3 text-white">{{ course.title_en }}</h1>
                    <p v-if="course.title_ne" class="mt-1.5 text-lg font-medium text-accent">{{ course.title_ne }}</p>
                    <p v-if="course.description_en" class="mt-4 max-w-2xl leading-relaxed text-primary-light">{{ course.description_en }}</p>
                    <div class="mt-6 flex flex-wrap gap-2 text-[13px] font-semibold text-white">
                        <span v-if="course.instructor" class="rounded-full bg-white/10 px-3 py-1.5">By {{ course.instructor }}</span>
                        <span v-if="course.lessons_count" class="rounded-full bg-white/10 px-3 py-1.5">{{ course.lessons_count }} lessons</span>
                        <span v-if="duration" class="rounded-full bg-white/10 px-3 py-1.5">{{ duration }} content</span>
                        <span class="rounded-full bg-white/10 px-3 py-1.5 capitalize">{{ course.level }} level</span>
                        <span class="rounded-full bg-white/10 px-3 py-1.5">{{ course.language_mode === 'bilingual' ? 'Nepali + English' : course.language_mode }}</span>
                        <span v-if="course.certificate_enabled" class="rounded-full bg-white/10 px-3 py-1.5">Certificate on completion</span>
                    </div>
                </div>
                <div class="overflow-hidden rounded-3xl bg-white shadow-2xl">
                    <div class="relative aspect-[16/9]">
                        <img v-if="course.thumbnail_url" :src="course.thumbnail_url" :alt="course.title_en" class="h-full w-full object-cover" />
                        <div v-else class="flex h-full w-full items-center justify-center bg-gradient-to-br from-navy via-primary to-primary-dark">
                            <span class="text-5xl font-extrabold text-white/90">{{ initials }}</span>
                        </div>
                        <span v-if="course.discount_percent" class="absolute left-3 top-3 rounded-full bg-accent px-2.5 py-1 text-[11px] font-bold uppercase text-navy">{{ course.discount_percent }}% off</span>
                    </div>
                    <div class="p-5">
                        <div class="flex items-baseline gap-2">
                            <span v-if="course.access_type === 'free'" class="text-2xl font-extrabold text-emerald-700">Free</span>
                            <template v-else>
                                <span class="text-2xl font-extrabold text-heading">{{ money(course.price) }}</span>
                                <span v-if="course.compare_at_price" class="text-body line-through">{{ money(course.compare_at_price) }}</span>
                            </template>
                        </div>
                        <div class="mt-4">
                            <Link v-if="enrolled" :href="`/student/courses/${course.id}`"
                                class="flex min-h-[52px] items-center justify-center rounded-xl bg-primary text-[15px] font-bold text-white hover:bg-primary-dark">
                                Continue Learning
                            </Link>
                            <button v-else-if="authUser && isStudent && course.access_type === 'free'" type="button" @click="enrollFree"
                                class="flex min-h-[52px] w-full items-center justify-center rounded-xl bg-accent text-[15px] font-bold text-navy hover:bg-amber-400">
                                Enroll Free
                            </button>
                            <button v-else-if="authUser && isStudent" type="button" @click="addToCart"
                                class="flex min-h-[52px] w-full items-center justify-center rounded-xl bg-accent text-[15px] font-bold text-navy hover:bg-amber-400">
                                Enroll Now
                            </button>
                            <Link v-else-if="!authUser" href="/login"
                                class="flex min-h-[52px] items-center justify-center rounded-xl bg-accent text-[15px] font-bold text-navy hover:bg-amber-400">
                                Login to Enroll
                            </Link>
                            <p v-else class="rounded-xl bg-surface px-4 py-3 text-center text-sm font-medium">
                                Enrollment is available from a student account.
                            </p>
                        </div>
                        <ul class="mt-4 space-y-2 text-sm text-body">
                            <li class="flex items-center gap-2"><CategoryIcon name="play" class="h-4 w-4 text-primary" /> {{ course.lessons_count || 0 }} lessons, learn at your pace</li>
                            <li class="flex items-center gap-2"><CategoryIcon name="globe" class="h-4 w-4 text-primary" /> Nepali and English support</li>
                            <li v-if="course.certificate_enabled" class="flex items-center gap-2"><CategoryIcon name="award" class="h-4 w-4 text-primary" /> Certificate on completion</li>
                            <li class="flex items-center gap-2"><CategoryIcon name="chart" class="h-4 w-4 text-primary" /> Progress tracking and analytics</li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <section class="bg-surface">
            <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                <div class="grid gap-10 lg:grid-cols-[1.6fr_1fr]">
                    <div>
                        <h2>Course Curriculum</h2>
                        <p class="mt-2 text-sm">Lesson titles are shown for preview. Full content unlocks after enrollment.</p>
                        <div v-if="sections.length || unsectionedLessons.length" class="mt-6 space-y-4">
                            <div v-for="section in sections" :key="section.id" class="overflow-hidden rounded-2xl border border-line bg-white">
                                <h3 class="border-b border-line bg-surface px-5 py-3.5">{{ section.title_en }}</h3>
                                <ul>
                                    <li v-for="lesson in section.lessons" :key="lesson.id"
                                        class="flex min-h-[52px] items-center gap-3 border-b border-line px-5 py-2.5 last:border-0">
                                        <CategoryIcon name="play" class="h-5 w-5 shrink-0 text-primary" />
                                        <span class="flex-1 text-[15px] font-medium text-heading">{{ lesson.title_en }}</span>
                                        <span v-if="lesson.is_free_preview" class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-bold uppercase text-emerald-800">Preview</span>
                                        <span v-if="lesson.duration_minutes" class="text-[13px] text-body">{{ lesson.duration_minutes }} min</span>
                                    </li>
                                </ul>
                            </div>
                            <div v-if="unsectionedLessons.length" class="overflow-hidden rounded-2xl border border-line bg-white">
                                <h3 class="border-b border-line bg-surface px-5 py-3.5">Lessons</h3>
                                <ul>
                                    <li v-for="lesson in unsectionedLessons" :key="lesson.id"
                                        class="flex min-h-[52px] items-center gap-3 border-b border-line px-5 py-2.5 last:border-0">
                                        <CategoryIcon name="play" class="h-5 w-5 shrink-0 text-primary" />
                                        <span class="flex-1 text-[15px] font-medium text-heading">{{ lesson.title_en }}</span>
                                        <span v-if="lesson.is_free_preview" class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-bold uppercase text-emerald-800">Preview</span>
                                        <span v-if="lesson.duration_minutes" class="text-[13px] text-body">{{ lesson.duration_minutes }} min</span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                        <p v-else class="mt-6 rounded-2xl border border-dashed border-line bg-white px-6 py-10 text-center text-sm">
                            Curriculum will be published here as lessons are added.
                        </p>
                        <div v-if="course.description_ne" class="mt-8 rounded-2xl border border-line bg-white p-6">
                            <h3>पाठ्यक्रम बारे</h3>
                            <p class="mt-2 leading-relaxed">{{ course.description_ne }}</p>
                        </div>
                    </div>
                    <aside>
                        <div class="rounded-2xl border border-line bg-white p-6">
                            <h3>Your Instructor</h3>
                            <div class="mt-4 flex items-center gap-3">
                                <span class="flex h-14 w-14 items-center justify-center rounded-full bg-primary-light text-lg font-extrabold text-primary-dark">
                                    {{ (course.instructor || 'PM').split(/\s+/).slice(0,2).map(w=>w[0]).join('').toUpperCase() }}
                                </span>
                                <div>
                                    <p class="font-bold text-heading">{{ course.instructor || 'ParikshyaMantra Team' }}</p>
                                    <p class="text-sm">Verified instructor</p>
                                </div>
                            </div>
                            <Link href="/mock-tests?free=1" class="mt-5 flex min-h-[48px] items-center justify-center rounded-xl border border-line text-sm font-bold text-primary hover:border-primary">
                                Try a Free Mock Test
                            </Link>
                        </div>
                    </aside>
                </div>

                <div v-if="related.length" class="mt-14">
                    <SectionHeading title="Related Courses" link-href="/courses" link-label="All courses" />
                    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                        <CourseCard v-for="c in related" :key="c.id" :course="c" />
                    </div>
                </div>
            </div>
        </section>
    </PublicLayout>
</template>
