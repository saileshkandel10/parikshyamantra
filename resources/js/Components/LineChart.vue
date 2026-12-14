<script setup>
import { computed } from 'vue';
const props = defineProps({
    points: { type: Array, default: () => [] }, // [{label, value, secondary?}]
    max: { type: Number, default: null },
    suffix: { type: String, default: '' },
});
const W = 640, H = 200, PAD = 28;
const maxV = computed(() => props.max ?? Math.max(10, ...props.points.map(p => Math.max(p.value ?? 0, p.secondary ?? 0))));
const xy = (i, v) => [PAD + (props.points.length > 1 ? i * (W - PAD * 2) / (props.points.length - 1) : (W - PAD * 2) / 2),
    H - PAD - ((v ?? 0) / maxV.value) * (H - PAD * 2)];
const line = (key) => props.points.map((p, i) => xy(i, p[key]).join(',')).join(' ');
const hasSecondary = computed(() => props.points.some(p => p.secondary !== null && p.secondary !== undefined));
</script>
<template>
    <div v-if="points.length" class="overflow-x-auto">
        <svg :viewBox="`0 0 ${W} ${H}`" class="min-w-[480px] w-full" role="img" aria-label="Trend chart">
            <line :x1="PAD" :y1="H - PAD" :x2="W - PAD" :y2="H - PAD" stroke="var(--border)" />
            <polyline v-if="hasSecondary" :points="line('secondary')" fill="none" stroke="var(--accent)" stroke-width="2" stroke-dasharray="5 4" />
            <polyline :points="line('value')" fill="none" stroke="var(--primary)" stroke-width="2.5" />
            <g v-for="(p, i) in points" :key="i">
                <circle :cx="xy(i, p.value)[0]" :cy="xy(i, p.value)[1]" r="3.5" fill="var(--primary)">
                    <title>{{ p.label }}: {{ p.value }}{{ suffix }}</title>
                </circle>
                <text :x="xy(i, p.value)[0]" :y="H - 8" text-anchor="middle" font-size="10" fill="var(--text)">{{ p.label }}</text>
            </g>
        </svg>
    </div>
    <p v-else class="text-sm text-body">No data yet for this period.</p>
</template>
