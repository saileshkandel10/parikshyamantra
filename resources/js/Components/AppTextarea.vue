<script setup>
import { computed, useId } from 'vue';

const model = defineModel({ type: String, default: '' });

const props = defineProps({
    label: { type: String, default: null },
    placeholder: { type: String, default: null },
    hint: { type: String, default: null },
    error: { type: String, default: null },
    rows: { type: Number, default: 4 },
    required: { type: Boolean, default: false },
});

const id = useId();
const describedBy = computed(() => {
    const ids = [];
    if (props.hint) ids.push(`${id}-hint`);
    if (props.error) ids.push(`${id}-error`);
    return ids.length ? ids.join(' ') : undefined;
});
</script>

<template>
    <div>
        <label v-if="label" :for="id" class="mb-1.5 block text-sm font-semibold text-heading">
            {{ label }}<span v-if="required" class="text-accent" aria-hidden="true"> *</span>
        </label>
        <textarea
            :id="id"
            v-model="model"
            :rows="rows"
            :placeholder="placeholder"
            :required="required"
            :aria-invalid="error ? 'true' : undefined"
            :aria-describedby="describedBy"
            class="w-full rounded-xl border bg-white px-3.5 py-2.5 text-[15px] text-heading placeholder:text-body/70 focus:outline-2"
            :class="error ? 'border-red-400 focus:outline-red-400' : 'border-line focus:border-primary focus:outline-primary'"
        />
        <p v-if="hint && !error" :id="`${id}-hint`" class="mt-1.5 text-[13px] text-body">{{ hint }}</p>
        <p v-if="error" :id="`${id}-error`" role="alert" class="mt-1.5 text-[13px] font-medium text-red-600">{{ error }}</p>
    </div>
</template>
