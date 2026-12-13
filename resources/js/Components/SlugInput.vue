<script setup>
import { watch } from 'vue';
import AppInput from '@/Components/AppInput.vue';

const model = defineModel({ type: String, default: '' });
const props = defineProps({
    source: { type: String, default: '' },
    label: { type: String, default: 'Slug' },
    hint: { type: String, default: null },
    error: { type: String, default: null },
    required: { type: Boolean, default: true },
});

function slugify(value) {
    return String(value ?? '').toLowerCase().trim()
        .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
}

// Auto-suggest from the English name until the slug is edited manually
// to something different from the suggestion.
watch(() => props.source, (value, previous) => {
    if (!model.value || model.value === slugify(previous)) {
        model.value = slugify(value);
    }
});
</script>

<template>
    <AppInput v-model="model" :label="label" :hint="hint" :error="error" :required="required" placeholder="e.g. loksewa-section-officer" />
</template>
