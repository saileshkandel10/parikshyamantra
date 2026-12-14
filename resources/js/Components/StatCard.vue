<script setup>
import { computed } from 'vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppIcon from '@/Components/AppIcon.vue';

const props = defineProps({
    label: { type: String, required: true },
    value: { type: [Number, String], required: true },
    note: { type: String, default: null },
    href: { type: String, default: null },
    action: { type: String, default: null },
    icon: { type: String, default: null },
});

const LABEL_ICONS = [
    [/revenue|commission|earnings|paid orders|wallet|payout/i, 'wallet'],
    [/pending proofs|proof/i, 'file-check'],
    [/refund/i, 'refresh'],
    [/users|students|teachers|institutions|organizations/i, 'users'],
    [/active users/i, 'zap'],
    [/attempts|tests attempted|exam/i, 'clipboard-check'],
    [/courses|enrollments|learning progress/i, 'play-circle'],
    [/average score|score/i, 'target'],
    [/streak/i, 'flame'],
    [/attendance/i, 'user-check'],
    [/upcoming/i, 'calendar'],
    [/api key/i, 'key'],
    [/provider|model|mode/i, 'sparkles'],
    [/usage/i, 'chart-bar'],
    [/orders/i, 'shopping-cart'],
];

const iconName = computed(() => {
    if (props.icon) return props.icon;
    for (const [pattern, icon] of LABEL_ICONS) {
        if (pattern.test(props.label)) return icon;
    }
    return 'chart-bar';
});
</script>

<template>
    <AppCard class="group transition-all duration-300 hover:-translate-y-0.5 hover:shadow-lg hover:shadow-primary/10">
        <div class="flex items-start justify-between gap-3">
            <p class="text-sm font-medium">{{ label }}</p>
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-light/60 text-primary transition-all duration-300 group-hover:bg-primary group-hover:text-white">
                <AppIcon :name="iconName" class="h-5 w-5" />
            </span>
        </div>
        <p class="mt-1 text-[32px] font-bold leading-none text-heading">{{ value }}</p>
        <p v-if="note" class="mt-2 text-[13px]">{{ note }}</p>
        <AppButton v-if="href && action" variant="ghost" size="sm" :href="href" class="mt-2 -ml-3">
            {{ action }}
            <AppIcon name="arrow-right" class="ml-1 h-4 w-4 transition-transform duration-200 group-hover:translate-x-0.5" />
        </AppButton>
    </AppCard>
</template>
