<script setup>
import AppModal from '@/Components/AppModal.vue';
import AppButton from '@/Components/AppButton.vue';

const open = defineModel({ type: Boolean, default: false });
defineProps({
    title: { type: String, required: true },
    message: { type: String, required: true },
    confirmLabel: { type: String, default: 'Confirm' },
    danger: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
});
defineEmits(['confirm']);
</script>

<template>
    <AppModal v-model="open" :title="title">
        <p class="text-sm">{{ message }}</p>
        <template #footer>
            <div class="flex flex-wrap justify-end gap-2">
                <AppButton variant="outline" @click="open = false">Cancel</AppButton>
                <AppButton :variant="danger ? 'accent' : 'primary'" :loading="loading" @click="$emit('confirm')">
                    {{ confirmLabel }}
                </AppButton>
            </div>
        </template>
    </AppModal>
</template>
