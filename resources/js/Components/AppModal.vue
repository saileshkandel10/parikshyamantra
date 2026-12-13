<script setup>
import { onBeforeUnmount, watch } from 'vue';

const open = defineModel({ type: Boolean, default: false });

defineProps({
    title: { type: String, default: null },
});

function onKeydown(event) {
    if (event.key === 'Escape') open.value = false;
}

watch(open, (value) => {
    if (value) {
        document.addEventListener('keydown', onKeydown);
        document.body.style.overflow = 'hidden';
    } else {
        document.removeEventListener('keydown', onKeydown);
        document.body.style.overflow = '';
    }
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKeydown);
    document.body.style.overflow = '';
});
</script>

<template>
    <Teleport to="body">
        <div v-if="open" class="fixed inset-0 z-50 flex items-end justify-center p-0 sm:items-center sm:p-6" role="dialog" aria-modal="true" :aria-label="title">
            <div class="absolute inset-0 bg-heading/50" @click="open = false" />
            <div class="relative max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-t-3xl bg-white shadow-xl sm:rounded-3xl">
                <div class="flex items-center justify-between gap-4 border-b border-line px-5 py-4 sm:px-6">
                    <h3>{{ title }}</h3>
                    <button
                        type="button"
                        class="-mr-2 flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl text-body hover:bg-surface hover:text-heading"
                        aria-label="Close dialog"
                        @click="open = false"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M6 6l12 12M18 6L6 18" stroke-linecap="round" />
                        </svg>
                    </button>
                </div>
                <div class="px-5 py-5 sm:px-6">
                    <slot />
                </div>
                <div v-if="$slots.footer" class="border-t border-line px-5 py-4 sm:px-6">
                    <slot name="footer" />
                </div>
            </div>
        </div>
    </Teleport>
</template>
