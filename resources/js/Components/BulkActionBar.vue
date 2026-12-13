<script setup>
import AppButton from '@/Components/AppButton.vue';

defineProps({
    count: { type: Number, required: true },
    canManage: { type: Boolean, default: false },
    canDelete: { type: Boolean, default: false },
    trashedView: { type: Boolean, default: false },
});
defineEmits(['action', 'clear']);
</script>

<template>
    <div v-if="count > 0" class="mb-4 flex flex-wrap items-center gap-2 rounded-2xl border border-primary-light bg-primary-light/25 px-4 py-3">
        <span class="text-sm font-semibold text-heading">{{ count }} selected</span>
        <template v-if="!trashedView">
            <AppButton v-if="canManage" size="sm" variant="outline" @click="$emit('action', 'activate')">Activate</AppButton>
            <AppButton v-if="canManage" size="sm" variant="outline" @click="$emit('action', 'deactivate')">Deactivate</AppButton>
            <AppButton v-if="canDelete" size="sm" variant="accent" @click="$emit('action', 'delete')">Move to trash</AppButton>
        </template>
        <AppButton v-else-if="canDelete" size="sm" @click="$emit('action', 'restore')">Restore</AppButton>
        <AppButton size="sm" variant="ghost" @click="$emit('clear')">Clear selection</AppButton>
    </div>
</template>
