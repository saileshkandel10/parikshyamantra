<script setup>
import { ref } from 'vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppButton from '@/Components/AppButton.vue';

const props = defineProps({
    filters: { type: Object, default: () => ({}) },
    filterFields: { type: Array, default: () => [] },
    searchPlaceholder: { type: String, default: 'Search English / Nepali name, slug or code' },
    titleField: { type: String, default: 'name_en' },
});
const emit = defineEmits(['apply']);

const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? '');
const sort = ref(props.filters.sort ?? 'sort_order');
const direction = ref(props.filters.direction ?? 'asc');
const values = ref(Object.fromEntries(props.filterFields.map((f) => [f.name, props.filters[f.name] ?? ''])));

function apply() {
    emit('apply', {
        search: search.value || undefined,
        status: status.value || undefined,
        sort: sort.value !== 'sort_order' ? sort.value : undefined,
        direction: direction.value !== 'asc' ? direction.value : undefined,
        ...Object.fromEntries(Object.entries(values.value).map(([k, v]) => [k, v === '' ? undefined : v])),
    });
}
function reset() {
    search.value = ''; status.value = ''; sort.value = 'sort_order'; direction.value = 'asc';
    values.value = Object.fromEntries(props.filterFields.map((f) => [f.name, '']));
    apply();
}
</script>

<template>
    <AppCard class="mb-5">
        <form class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" @submit.prevent="apply">
            <AppInput v-model="search" label="Search" :placeholder="searchPlaceholder" />
            <AppSelect
                v-model="status" label="Status"
                :options="[
                    { value: 'active', label: 'Active' },
                    { value: 'inactive', label: 'Inactive' },
                    { value: 'trashed', label: 'Trashed' },
                ]"
            >
                <option value="">All (excluding trash)</option>
            </AppSelect>
            <AppSelect
                v-for="field in filterFields" :key="field.name"
                v-model="values[field.name]" :label="field.label" :options="field.options"
            >
                <option value="">All</option>
            </AppSelect>
            <AppSelect
                v-model="sort" label="Sort by"
                :options="[
                    { value: 'sort_order', label: 'Sort order' },
                    { value: titleField, label: 'Name (English)' },
                    { value: 'created_at', label: 'Created date' },
                ]"
            />
            <AppSelect
                v-model="direction" label="Direction"
                :options="[{ value: 'asc', label: 'Ascending' }, { value: 'desc', label: 'Descending' }]"
            />
            <div class="flex items-end gap-2">
                <AppButton type="submit">Filter</AppButton>
                <AppButton variant="ghost" @click="reset">Reset</AppButton>
            </div>
        </form>
    </AppCard>
</template>
