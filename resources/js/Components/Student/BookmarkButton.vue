<script setup>
import { inject } from 'vue';
import { router } from '@inertiajs/vue3';
const props = defineProps({ type: String, id: Number, bookmarked: Boolean });
const route = inject('route');
function toggle() {
    router.post(route('student.bookmarks.toggle'), { type: props.type, id: props.id }, { preserveScroll: true });
}
</script>
<template>
    <button type="button" @click="toggle" :aria-pressed="bookmarked"
        class="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl border px-3 text-sm font-semibold transition"
        :class="bookmarked ? 'border-accent bg-accent/10 text-accent' : 'border-line bg-white text-heading hover:border-primary hover:text-primary'">
        <svg class="h-4 w-4" viewBox="0 0 24 24" :fill="bookmarked ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="M6 3h12v18l-6-4-6 4z" stroke-linejoin="round" />
        </svg>
        {{ bookmarked ? 'Bookmarked' : 'Bookmark' }}
    </button>
</template>
