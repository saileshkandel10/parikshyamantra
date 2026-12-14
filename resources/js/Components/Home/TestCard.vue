<script setup>
import { Link } from '@inertiajs/vue3';
import CategoryIcon from './CategoryIcon.vue';
defineProps({ test: { type: Object, required: true } });
const money = (v) => 'NPR ' + Number(v || 0).toLocaleString('en-IN');
</script>
<template>
    <article class="group pm-card flex h-full flex-col rounded-3xl border border-line bg-white p-5 shadow-[0_2px_10px_rgba(11,37,69,0.05)]">
        <div class="flex items-center gap-2">
            <span class="rounded-full bg-primary-light px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-primary-dark">
                {{ test.is_previous_year ? 'Previous Year' : (test.test_type || 'mock') }}
            </span>
            <span v-if="test.access_type === 'free'" class="rounded-full bg-emerald-100 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-emerald-800">Free</span>
            <span v-else class="rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-amber-800">{{ money(test.price) }}</span>
        </div>
        <h3 class="mt-3 line-clamp-2 tracking-tight">{{ test.title_en }}</h3>
        <p v-if="test.title_ne" class="mt-0.5 line-clamp-1 text-[13px]">{{ test.title_ne }}</p>
        <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-[13px] text-body">
            <span v-if="test.questions_count" class="inline-flex items-center gap-1"><CategoryIcon name="file" class="h-4 w-4 text-primary" /> {{ test.questions_count }} questions</span>
            <span v-if="test.duration_minutes" class="inline-flex items-center gap-1"><CategoryIcon name="clock" class="h-4 w-4 text-primary" /> {{ test.duration_minutes }} min</span>
            <span v-if="test.total_marks" class="inline-flex items-center gap-1"><CategoryIcon name="target" class="h-4 w-4 text-primary" /> {{ test.total_marks }} marks</span>
            <span v-if="test.category">{{ test.category.name_en }}</span>
        </div>
        <div class="mt-auto pt-4">
            <Link :href="test.start_href"
                class="btn-lift flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-primary to-navy px-4 text-sm font-bold text-white shadow-sm">
                Start Test
                <svg class="arrow-move h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
            </Link>
        </div>
    </article>
</template>
