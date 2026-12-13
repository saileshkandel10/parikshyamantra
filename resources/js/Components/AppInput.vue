<script setup>
import { computed, useId } from 'vue';

const model = defineModel({ type: [String, Number], default: '' });

const props = defineProps({
    label: { type: String, default: null },
    type: { type: String, default: 'text' },
    placeholder: { type: String, default: null },
    hint: { type: String, default: null },
    error: { type: String, default: null },
    autocomplete: { type: String, default: null },
    inputmode: { type: String, default: null },
    name: { type: String, default: null },
    required: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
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
        <input
            :id="id"
            v-model="model"
            :type="type"
            :placeholder="placeholder"
            :autocomplete="autocomplete"
            :inputmode="inputmode"
            :name="name"
            :required="required"
            :disabled="disabled"
            :aria-invalid="error ? 'true' : undefined"
            :aria-describedby="describedBy"
            class="min-h-[44px] w-full rounded-xl border bg-white px-3.5 text-[15px] text-heading placeholder:text-body/70 focus:outline-2 focus:outline-offset-0 disabled:bg-surface"
            :class="error ? 'border-red-400 focus:outline-red-400' : 'border-line focus:border-primary focus:outline-primary'"
        />
        <p v-if="hint && !error" :id="`${id}-hint`" class="mt-1.5 text-[13px] text-body">{{ hint }}</p>
        <p v-if="error" :id="`${id}-error`" role="alert" class="mt-1.5 text-[13px] font-medium text-red-600">{{ error }}</p>
    </div>
</template>
