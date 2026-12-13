<script setup>
import AppBadge from '@/Components/AppBadge.vue';

defineProps({
    active: { type: Boolean, default: true },
    deleted: { type: Boolean, default: false },
});
</script>

<template>
    <AppBadge v-if="deleted" variant="accent">Trashed</AppBadge>
    <AppBadge v-else :variant="active ? 'success' : 'neutral'">{{ active ? 'Active' : 'Inactive' }}</AppBadge>
</template>
