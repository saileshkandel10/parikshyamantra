<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import CategoryIcon from './CategoryIcon.vue';

const props = defineProps({ course: { type: Object, required: true } });
const money = (v) => 'NPR ' + Number(v || 0).toLocaleString('en-IN');
const duration = computed(() => {
    const m = props.course.duration_minutes || 0;
    if (!m) return null;
    return m >= 60 ? `${Math.floor(m / 60)}h ${m % 60 ? (m % 60) + 'm' : ''}`.trim() : `${m}m`;
});
const initials = computed(() => (props.course.title_en || 'PM').split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase());
</script>
<template>
    <article class="group flex h-full flex-col overflow-hidden rounded-2xl border border-line bg-white shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-lg">
        <Link :href="course.href" class="relative block aspect-[16/9] overflow-hidden" :aria-label="course.title_en">
            <img v-if="course.thumbnail_url" :src="course.thumbnail_url" :alt="course.title_en" loading="lazy"
                class="h-full w-full object-cover transition duration-500 group-hover:scale-105" />
            <div v-else class="flex h-full w-full items-center justify-center bg-gradient-to-br from-navy via-primary to-primary-dark">
                <span class="text-4xl font-extrabold tracking-wide text-white/90">{{ initials }}</span>
                <CategoryIcon name="book" class="absolute bottom-3 right-3 h-8 w-8 text-white/30" />
            </div>
            <span v-if="course.access_type === 'free'"
                class="absolute left-3 top-3 rounded-full bg-emerald-600 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-white">Free</span>
            <span v-else-if="course.discount_percent"
                class="absolute left-3 top-3 rounded-full bg-accent px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-navy">{{ course.discount_percent }}% off</span>
            <span v-if="course.category" class="absolute bottom-3 left-3 rounded-full bg-navy/85 px-2.5 py-1 text-[11px] font-semibold text-white">
                {{ course.category.name_en }}
            </span>
        </Link>
        <div class="flex flex-1 flex-col p-4">
            <Link :href="course.href" class="line-clamp-2 text-[16px] font-bold leading-snug text-heading hover:text-primary">
                {{ course.title_en }}
            </Link>
            <p v-if="course.title_ne" class="mt-0.5 line-clamp-1 text-[13px]">{{ course.title_ne }}</p>
            <p v-if="course.instructor" class="mt-2 flex items-center gap-1.5 text-[13px] font-medium text-body">
                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-primary-light text-[10px] font-bold text-primary-dark">
                    {{ course.instructor.split(/\s+/).slice(0,2).map(w=>w[0]).join('').toUpperCase() }}
                </span>
                {{ course.instructor }}
            </p>
            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px] text-body">
                <span v-if="course.lessons_count" class="inline-flex items-center gap-1">
                    <CategoryIcon name="play" class="h-4 w-4 text-primary" /> {{ course.lessons_count }} lessons
                </span>
                <span v-if="duration" class="inline-flex items-center gap-1">
                    <CategoryIcon name="clock" class="h-4 w-4 text-primary" /> {{ duration }}
                </span>
                <span class="capitalize">{{ course.language_mode === 'bilingual' ? 'Nepali + English' : course.language_mode }}</span>
            </div>
            <div class="mt-auto flex items-end justify-between gap-3 pt-4">
                <div>
                    <span v-if="course.access_type === 'free'" class="text-lg font-extrabold text-emerald-700">Free</span>
                    <template v-else>
                        <span class="text-lg font-extrabold text-heading">{{ money(course.price) }}</span>
                        <span v-if="course.compare_at_price" class="ml-1.5 text-sm text-body line-through">{{ money(course.compare_at_price) }}</span>
                    </template>
                </div>
                <Link :href="course.href"
                    class="inline-flex min-h-[44px] items-center rounded-xl bg-accent px-4 text-sm font-bold text-navy transition hover:bg-amber-400">
                    Enroll Now
                </Link>
            </div>
        </div>
    </article>
</template>
