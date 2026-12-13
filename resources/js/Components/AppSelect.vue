<script setup>
import { useId } from 'vue';

const model = defineModel({ type: [String, Number], default: '' });

defineProps({
    label: { type: String, default: null },
    // options: [{ value, label }] or plain strings
    options: { type: Array, required: true },
    hint: { type: String, default: null },
    error: { type: String, default: null },
    required: { type: Boolean, default: false },
});

const id = useId();

function optionValue(option) {
    return typeof option === 'object' ? option.value : option;
}
function optionLabel(option) {
    return typeof option === 'object' ? option.label : option;
}
</script>

<template>
    <div>
        <label v-if="label" :for="id" class="mb-1.5 block text-sm font-semibold text-heading">
            {{ label }}<span v-if="required" class="text-accent" aria-hidden="true"> *</span>
        </label>
        <select
            :id="id"
            v-model="model"
            :required="required"
            :aria-invalid="error ? 'true' : undefined"
            class="min-h-[44px] w-full rounded-xl border bg-white px-3.5 text-[15px] text-heading focus:outline-2"
            :class="error ? 'border-red-400 focus:outline-red-400' : 'border-line focus:border-primary focus:outline-primary'"
        >
            <slot />
            <option v-for="option in options" :key="optionValue(option)" :value="optionValue(option)">
                {{ optionLabel(option) }}
            </option>
        </select>
        <p v-if="hint && !error" class="mt-1.5 text-[13px] text-body">{{ hint }}</p>
        <p v-if="error" role="alert" class="mt-1.5 text-[13px] font-medium text-red-600">{{ error }}</p>
    </div>
</template>
