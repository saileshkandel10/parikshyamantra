<script setup>
import { computed, inject } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import BilingualNameFields from '@/Components/BilingualNameFields.vue';
import DirectoryField from '@/Components/DirectoryField.vue';

const props = defineProps({
    module: { type: Object, required: true },
    fields: { type: Array, required: true },
    record: { type: Object, default: null },
    defaults: { type: Object, default: () => ({}) },
    targetOptions: { type: Object, default: null },
});

const route = inject('route');
const isEdit = computed(() => Boolean(props.record));

const initial = { ...props.defaults };
for (const field of props.fields) {
    if (field.type === 'file') initial[field.name] = null;
    else if (props.record && props.record.values[field.name] !== undefined && props.record.values[field.name] !== null) {
        initial[field.name] = props.record.values[field.name];
    }
}
if (props.module.key === 'references') initial.remove_document = false;

const form = useForm(initial);

// Group consecutive bilingual EN/NE fields into one paired row.
const groups = computed(() => {
    const result = [];
    const fields = props.fields;
    for (let i = 0; i < fields.length; i++) {
        const field = fields[i];
        const next = fields[i + 1];
        if (field.bilingual === 'en' && next?.bilingual === 'ne') {
            result.push({ type: 'bilingual', en: field, ne: next });
            i++;
        } else {
            result.push({ type: 'single', field });
        }
    }
    return result;
});

function bilingualLabel(field) {
    return field.label.replace(' (English)', '');
}

function submit() {
    if (isEdit.value) {
        form.post(route(`admin.${props.module.key}.update`, props.record.id), { forceFormData: true });
    } else {
        form.post(route(`admin.${props.module.key}.store`), { forceFormData: true });
    }
}
</script>

<template>
    <Head :title="`${isEdit ? 'Edit' : 'Create'} ${module.singular}`" />

    <AdminLayout>
        <PageHeader
            :title="`${isEdit ? 'Edit' : 'Create'} ${module.singular.toLowerCase()}`"
            :subtitle="isEdit ? record.title_en : `Add a new ${module.singular.toLowerCase()} to the examination directory.`"
        />

        <AppCard class="max-w-4xl">
            <form class="grid gap-5" @submit.prevent="submit">
                <template v-for="(group, index) in groups" :key="index">
                    <BilingualNameFields
                        v-if="group.type === 'bilingual'"
                        v-model:en="form[group.en.name]"
                        v-model:ne="form[group.ne.name]"
                        :label="bilingualLabel(group.en)"
                        :error-en="form.errors[group.en.name]"
                        :error-ne="form.errors[group.ne.name]"
                    />
                    <DirectoryField
                        v-else
                        :field="group.field"
                        :form="form"
                        :target-options="targetOptions"
                    />
                </template>

                <div v-if="module.key === 'references' && record?.document_url" class="rounded-xl border border-line bg-surface px-4 py-3">
                    <p class="text-sm">
                        Current document:
                        <a :href="record.document_url" target="_blank" rel="noopener" class="font-semibold text-primary hover:text-primary-dark">
                            View uploaded document
                        </a>
                    </p>
                    <label class="mt-2 flex min-h-[44px] cursor-pointer items-center gap-3">
                        <input v-model="form.remove_document" type="checkbox" class="h-5 w-5 accent-[#5A4BDA]" />
                        <span class="text-sm font-medium text-heading">Remove current document (a URL is then required)</span>
                    </label>
                </div>

                <div class="flex flex-wrap gap-2 border-t border-line pt-5">
                    <AppButton type="submit" :loading="form.processing">
                        {{ isEdit ? 'Save changes' : `Create ${module.singular.toLowerCase()}` }}
                    </AppButton>
                    <AppButton
                        variant="outline"
                        :href="isEdit ? route(`admin.${module.key}.show`, record.id) : route(`admin.${module.key}.index`)"
                    >
                        Cancel
                    </AppButton>
                </div>
            </form>
        </AppCard>
    </AdminLayout>
</template>
