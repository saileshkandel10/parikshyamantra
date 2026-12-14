<script setup>
import { Link } from '@inertiajs/vue3';
import CategoryIcon from './CategoryIcon.vue';
defineProps({ test: { type: Object, required: true } });
const money = (v) => 'NPR ' + Number(v || 0).toLocaleString('en-IN');
</script>
<template>
    <article class="flex h-full flex-col rounded-2xl border border-line bg-white p-5 shadow-sm transition duration-300 hover:-translate-y-1 hover:border-primary/40 hover:shadow-lg">
        <div class="flex items-center gap-2">
            <span class="rounded-full bg-primary-light px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-primary-dark">
                {{ test.is_previous_year ? 'Previous Year' : (test.test_type || 'mock') }}
            </span>
            <span v-if="test.access_type === 'free'" class="rounded-full bg-emerald-100 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-emerald-800">Free</span>
            <span v-else class="rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-amber-800">{{ money(test.price) }}</span>
        </div>
        <h3 class="mt-3 line-clamp-2">{{ test.title_en }}</h3>
        <p v-if="test.title_ne" class="mt-0.5 line-clamp-1 text-[13px]">{{ test.title_ne }}</p>
        <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-[13px] text-body">
            <span v-if="test.questions_count" class="inline-flex items-center gap-1"><CategoryIcon name="file" class="h-4 w-4 text-primary" /> {{ test.questions_count }} questions</span>
            <span v-if="test.duration_minutes" class="inline-flex items-center gap-1"><CategoryIcon name="clock" class="h-4 w-4 text-primary" /> {{ test.duration_minutes }} min</span>
            <span v-if="test.total_marks" class="inline-flex items-center gap-1"><CategoryIcon name="target" class="h-4 w-4 text-primary" /> {{ test.total_marks }} marks</span>
            <span v-if="test.category">{{ test.category.name_en }}</span>
        </div>
        <div class="mt-auto pt-4">
            <Link :href="test.start_href"
                class="flex min-h-[44px] items-center justify-center rounded-xl bg-primary px-4 text-sm font-bold text-white transition hover:bg-primary-dark">
                Start Test
            </Link>
        </div>
    </article>
</template>
