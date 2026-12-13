<script setup>
import AppSelect from '@/Components/AppSelect.vue';

// Tree select: option labels arrive pre-indented by depth from the server.
const model = defineModel({ type: [String, Number], default: '' });
defineProps({
    label: { type: String, required: true },
    options: { type: Array, required: true },
    hint: { type: String, default: null },
    error: { type: String, default: null },
    required: { type: Boolean, default: false },
    emptyLabel: { type: String, default: '— None (top level) —' },
});
</script>

<template>
    <AppSelect v-model="model" :label="label" :options="options" :hint="hint" :error="error" :required="required">
        <option v-if="!required" value="">{{ emptyLabel }}</option>
        <option v-else value="" disabled>Select…</option>
    </AppSelect>
</template>
