<script setup>
import { computed } from 'vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
import ParentSelect from '@/Components/ParentSelect.vue';
import SlugInput from '@/Components/SlugInput.vue';

/**
 * Renders one directory form field from the server field spec
 * (DirectoryModules). The parent form object is passed so slug
 * auto-suggestion and reference-target options can react to siblings.
 */
const props = defineProps({
    field: { type: Object, required: true },
    form: { type: Object, required: true },
    targetOptions: { type: Object, default: null },
});

const error = computed(() => props.form.errors?.[props.field.name] ?? null);
const slugSource = computed(() => props.form.name_en ?? props.form.title_en ?? '');
const selectOptions = computed(() => {
    if (props.field.reference_target) {
        return props.targetOptions?.[props.form.referenceable_type] ?? [];
    }
    return props.field.options ?? [];
});

function onFile(event) {
    props.form[props.field.name] = event.target.files?.[0] ?? null;
}
</script>

<template>
    <SlugInput
        v-if="field.slug"
        v-model="form[field.name]"
        :source="slugSource"
        :label="field.label"
        :hint="field.hint"
        :error="error"
        :required="field.required"
    />
    <ParentSelect
        v-else-if="field.type === 'select' && field.hierarchy"
        v-model="form[field.name]"
        :label="field.label"
        :options="selectOptions"
        :hint="field.hint"
        :error="error"
        :required="field.required"
    />
    <AppSelect
        v-else-if="field.type === 'select'"
        v-model="form[field.name]"
        :label="field.label"
        :options="selectOptions"
        :hint="field.hint"
        :error="error"
        :required="field.required"
    >
        <option value="" :disabled="field.required">{{ field.required ? 'Select…' : '— None —' }}</option>
    </AppSelect>
    <AppTextarea
        v-else-if="field.type === 'textarea'"
        v-model="form[field.name]"
        :label="field.label"
        :hint="field.hint"
        :error="error"
        :required="field.required"
        :rows="3"
    />
    <label v-else-if="field.type === 'checkbox'" class="flex min-h-[44px] cursor-pointer items-start gap-3 rounded-xl border border-line px-4 py-3">
        <input v-model="form[field.name]" type="checkbox" class="mt-0.5 h-5 w-5 shrink-0 accent-[#5A4BDA]" />
        <span>
            <span class="block text-sm font-semibold text-heading">{{ field.label }}</span>
            <span v-if="field.hint" class="mt-0.5 block text-[13px]">{{ field.hint }}</span>
        </span>
    </label>
    <div v-else-if="field.type === 'file'">
        <label class="mb-1.5 block text-sm font-semibold text-heading">{{ field.label }}</label>
        <input
            type="file"
            accept=".pdf,.jpg,.jpeg,.png,.webp"
            class="min-h-[44px] w-full rounded-xl border border-line bg-white px-3.5 py-2 text-[15px] text-heading file:mr-3 file:rounded-lg file:border-0 file:bg-primary-light/50 file:px-3 file:py-1.5 file:font-semibold file:text-primary-dark"
            @change="onFile"
        />
        <p v-if="field.hint && !error" class="mt-1.5 text-[13px]">{{ field.hint }}</p>
        <p v-if="error" role="alert" class="mt-1.5 text-[13px] font-medium text-red-600">{{ error }}</p>
    </div>
    <AppInput
        v-else
        v-model="form[field.name]"
        :label="field.label"
        :type="field.type === 'number' ? 'number' : field.type === 'date' ? 'date' : 'text'"
        :hint="field.hint"
        :error="error"
        :required="field.required"
        :inputmode="field.type === 'number' ? 'decimal' : null"
    />
</template>
