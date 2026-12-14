<script setup>
import { inject } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import BookmarkButton from '@/Components/Student/BookmarkButton.vue';
defineProps({ test: Object });
const route = inject('route');
const fmt = (d) => d ? new Date(d).toLocaleString('en-GB', { day:'numeric', month:'short', hour:'numeric', minute:'2-digit' }) : null;
</script>
<template>
    <AppCard>
        <div class="flex flex-wrap items-center gap-2">
            <AppBadge class="capitalize">{{ test.test_type }}</AppBadge>
            <AppBadge v-if="test.access_type === 'paid'" variant="accent">Paid · {{ test.currency }} {{ test.price }}</AppBadge>
            <AppBadge v-else>Free</AppBadge>
            <AppBadge v-if="test.in_progress_attempt_id" variant="accent">In progress</AppBadge>
            <AppBadge v-else-if="!test.available" variant="neutral">Not available now</AppBadge>
        </div>
        <Link :href="route('student.tests.show', test.id)" class="mt-2 block text-lg font-semibold text-heading hover:text-primary">{{ test.title_en }}</Link>
        <p class="text-sm">{{ test.title_ne }}</p>
        <p v-if="test.reason" class="mt-1 text-[13px] font-medium text-primary">{{ test.reason }}</p>
        <p class="mt-2 text-sm">
            <span v-if="test.examination">{{ test.examination.name_en }} · </span>
            {{ test.question_count }} questions · {{ test.total_marks }} marks · {{ test.duration_minutes }} min
        </p>
        <p class="text-sm">Attempts: {{ test.attempts_used }} used<template v-if="test.attempts_remaining !== null"> · {{ test.attempts_remaining }} remaining</template><template v-else> · unlimited</template></p>
        <p v-if="test.starts_at" class="text-[13px]">Window: {{ fmt(test.starts_at) }}<template v-if="test.ends_at"> – {{ fmt(test.ends_at) }}</template></p>
        <div class="mt-3 flex flex-wrap gap-2">
            <AppButton size="sm" :href="route('student.tests.show', test.id)">{{ test.in_progress_attempt_id ? 'Resume test' : 'View test' }}</AppButton>
            <BookmarkButton type="exam_test" :id="test.id" :bookmarked="test.bookmarked" />
        </div>
    </AppCard>
</template>
