<script setup>
// Responsive table shell: horizontal scroll on small screens instead of
// breaking the page layout. Columns/rows are provided via slots:
//   <AppTable><template #head>…</template><template #body>…</template></AppTable>
defineProps({
    caption: { type: String, default: null },
});
</script>

<template>
    <div class="overflow-x-auto rounded-2xl border border-line bg-white">
        <table class="min-w-full divide-y divide-line text-left text-sm">
            <caption v-if="caption" class="sr-only">{{ caption }}</caption>
            <thead class="bg-surface text-[13px] font-semibold uppercase tracking-wide text-heading">
                <slot name="head" />
            </thead>
            <tbody class="divide-y divide-line">
                <slot name="body" />
            </tbody>
        </table>
        <div v-if="$slots.empty" class="px-5 py-8">
            <slot name="empty" />
        </div>
    </div>
</template>
