<script setup>
defineProps({
    padded: { type: Boolean, default: true },
});
</script>

<template>
    <div class="rounded-2xl border border-line bg-white shadow-[0_1px_3px_rgba(27,33,36,0.05)]">
        <div v-if="$slots.header" class="border-b border-line px-5 py-4 sm:px-6">
            <slot name="header" />
        </div>
        <div :class="padded ? 'px-5 py-5 sm:px-6' : ''">
            <slot />
        </div>
        <div v-if="$slots.footer" class="border-t border-line px-5 py-4 sm:px-6">
            <slot name="footer" />
        </div>
    </div>
</template>
