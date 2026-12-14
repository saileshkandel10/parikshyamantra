<script setup>
import { Link } from '@inertiajs/vue3';
import AppIcon from '@/Components/AppIcon.vue';

// items: [{ label, href, active, icon? }] or section headings { heading: true, label }
defineProps({
    items: { type: Array, required: true },
    label: { type: String, default: 'Dashboard navigation' },
});

defineEmits(['navigate']);

// Distinct icon per nav label — explicit item.icon wins; otherwise the
// label is matched against this map so no two items share the old grid.
const LABEL_ICONS = [
    [/^dashboard$|finance dashboard/i, 'dashboard'],
    [/analytics|performance|weak-topic/i, 'chart-line'],
    [/ai settings/i, 'sparkles'],
    [/ai draft|study assistant|summarizer/i, 'sparkles'],
    [/planner/i, 'calendar-check'],
    [/teacher applications|become a teacher/i, 'graduation-cap'],
    [/institution applications|register institution|institutions|organizations/i, 'building'],
    [/subscription/i, 'refresh'],
    [/invoices/i, 'receipt'],
    [/categories/i, 'layers'],
    [/exam organizations/i, 'landmark'],
    [/examinations|my examinations/i, 'clipboard-list'],
    [/levels|positions/i, 'layers'],
    [/syllabus/i, 'list-checks'],
    [/subjects/i, 'book'],
    [/subtopics/i, 'list'],
    [/topics/i, 'list'],
    [/references/i, 'link'],
    [/new question|new test|new course/i, 'plus'],
    [/questions/i, 'help-circle'],
    [/passages/i, 'book-open'],
    [/review queue|course reviews/i, 'eye'],
    [/import/i, 'upload'],
    [/re-evaluations/i, 'refresh'],
    [/mock tests|practice tests|all tests|^tests$|my tests/i, 'clipboard-check'],
    [/exam directory/i, 'compass'],
    [/results/i, 'trophy'],
    [/courses/i, 'play-circle'],
    [/study materials|study resources/i, 'folder'],
    [/certificates/i, 'award'],
    [/assignments/i, 'file-text'],
    [/live classes/i, 'radio'],
    [/invitations/i, 'mail'],
    [/commission/i, 'percent'],
    [/commerce orders|^orders|orders & payments/i, 'shopping-cart'],
    [/payment proofs/i, 'file-check'],
    [/refunds/i, 'refresh'],
    [/transactions/i, 'credit-card'],
    [/ledger/i, 'book'],
    [/revenue reports|^reports$/i, 'chart-bar'],
    [/packages/i, 'package'],
    [/coupons/i, 'percent'],
    [/student plans/i, 'users'],
    [/finance settings/i, 'settings'],
    [/manual orders/i, 'wallet'],
    [/payouts|earnings/i, 'wallet'],
    [/pages/i, 'file-text'],
    [/articles/i, 'newspaper'],
    [/notices/i, 'megaphone'],
    [/banners/i, 'image'],
    [/navigation menus/i, 'menu'],
    [/communication/i, 'message'],
    [/roles|members/i, 'shield'],
    [/permissions/i, 'key'],
    [/audit/i, 'history'],
    [/users/i, 'users'],
    [/teachers|teacher profile|teacher application/i, 'graduation-cap'],
    [/students/i, 'users'],
    [/groups|batches/i, 'users'],
    [/schedules/i, 'calendar'],
    [/attendance/i, 'user-check'],
    [/profile/i, 'user'],
    [/notifications/i, 'bell'],
    [/cart/i, 'shopping-cart'],
    [/history/i, 'history'],
    [/bookmarks/i, 'bookmark'],
];

function iconFor(item) {
    if (item.icon) return item.icon;
    const label = item.label ?? '';
    for (const [pattern, icon] of LABEL_ICONS) {
        if (pattern.test(label)) return icon;
    }
    return 'circle';
}
</script>

<template>
    <nav :aria-label="label" class="space-y-0.5">
        <template v-for="(item, index) in items" :key="item.href ?? `heading-${index}`">
            <p
                v-if="item.heading"
                class="px-3 pb-1.5 pt-6 text-[11px] font-bold uppercase tracking-[0.14em] text-white/45 first:pt-1"
            >
                {{ item.label }}
            </p>
            <Link
                v-else
                :href="item.href"
                class="group relative flex min-h-[44px] items-center gap-3 rounded-xl px-3 text-[14.5px] font-medium transition-all duration-200 hover:translate-x-0.5"
                :class="item.active
                    ? 'bg-gradient-to-r from-primary to-primary-dark font-semibold text-white shadow-lg shadow-black/25'
                    : 'text-white/75 hover:bg-white/[0.07] hover:text-white'"
                :aria-current="item.active ? 'page' : undefined"
                @click="$emit('navigate')"
            >
                <span
                    v-if="item.active"
                    class="absolute left-0 top-1/2 h-6 w-1 -translate-y-1/2 rounded-r-full bg-accent"
                    aria-hidden="true"
                />
                <span
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg transition-all duration-200 group-hover:scale-110"
                    :class="item.active
                        ? 'bg-white/15 text-accent'
                        : 'bg-white/[0.06] text-white/60 group-hover:bg-accent/15 group-hover:text-accent'"
                >
                    <AppIcon :name="iconFor(item)" class="h-[18px] w-[18px]" />
                </span>
                <span class="truncate">{{ item.label }}</span>
            </Link>
        </template>
    </nav>
</template>
