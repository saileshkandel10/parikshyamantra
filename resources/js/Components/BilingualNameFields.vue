<script setup>
import AppInput from '@/Components/AppInput.vue';

const en = defineModel('en', { type: String, default: '' });
const ne = defineModel('ne', { type: String, default: '' });
defineProps({
    label: { type: String, default: 'Name' },
    errorEn: { type: String, default: null },
    errorNe: { type: String, default: null },
});
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <AppInput v-model="en" :label="`${label} (English)`" :error="errorEn" required />
        <AppInput v-model="ne" :label="`${label} (नेपाली)`" :error="errorNe" required />
    </div>
</template>
