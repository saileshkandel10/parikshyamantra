<script setup>
import { computed, inject, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppButton from '@/Components/AppButton.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AdminDataTable from '@/Components/AdminDataTable.vue';
import FilterBar from '@/Components/FilterBar.vue';
import BulkActionBar from '@/Components/BulkActionBar.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    module: { type: Object, required: true },
    items: { type: Object, required: true },
    columns: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    filterFields: { type: Array, default: () => [] },
    abilities: { type: Object, default: () => ({}) },
});

const route = inject('route');
const selected = ref([]);
const trashedView = computed(() => props.filters.status === 'trashed');

const confirm = ref({ open: false, title: '', message: '', label: 'Confirm', danger: false, run: null });

function applyFilters(values) {
    selected.value = [];
    router.get(route(`admin.${props.module.key}.index`), values, { preserveState: true, preserveScroll: true });
}

function ask({ title, message, label, danger = false, run }) {
    confirm.value = { open: true, title, message, label, danger, run };
}
function runConfirm() {
    confirm.value.open = false;
    confirm.value.run?.();
}

function toggleItem(item) {
    router.post(route(`admin.${props.module.key}.toggle`, item.id), {}, { preserveScroll: true });
}
function deleteItem(item) {
    ask({
        title: `Move ${props.module.singular.toLowerCase()} to trash?`,
        message: `“${item.title_en}” will be soft-deleted and hidden from the public directory.${item.child_count > 0 ? ` Warning: it has ${item.child_count} related record(s).` : ''} You can restore it from the trash filter.`,
        label: 'Move to trash',
        danger: true,
        run: () => router.delete(route(`admin.${props.module.key}.destroy`, item.id), { preserveScroll: true }),
    });
}
function restoreItem(item) {
    router.post(route(`admin.${props.module.key}.restore`, item.id), {}, { preserveScroll: true });
}
function forceDeleteItem(item) {
    ask({
        title: 'Permanently delete?',
        message: `“${item.title_en}” will be permanently deleted. This cannot be undone.${item.child_count > 0 ? ` It still has ${item.child_count} related record(s), so deletion will be blocked until they are removed or reassigned.` : ''}`,
        label: 'Delete permanently',
        danger: true,
        run: () => router.delete(route(`admin.${props.module.key}.force-destroy`, item.id), { preserveScroll: true }),
    });
}
function bulkAction(action) {
    const labels = { activate: 'Activate', deactivate: 'Deactivate', delete: 'Move to trash', restore: 'Restore' };
    ask({
        title: `${labels[action]} ${selected.value.length} record(s)?`,
        message: action === 'delete'
            ? 'Selected records will be soft-deleted and can be restored from the trash filter.'
            : `The bulk ${action} action will be applied to the selected records.`,
        label: labels[action],
        danger: action === 'delete',
        run: () => router.post(route(`admin.${props.module.key}.bulk`), { action, ids: selected.value }, {
            preserveScroll: true,
            onSuccess: () => { selected.value = []; },
        }),
    });
}
</script>

<template>
    <Head :title="module.label" />

    <AdminLayout>
        <PageHeader
            :title="module.label"
            :subtitle="`Manage ${module.label.toLowerCase()} in English and Nepali. Categories and content are fully database-driven.`"
        >
            <template v-if="abilities.manage" #actions>
                <AppButton :href="route(`admin.${module.key}.create`)">Create {{ module.singular.toLowerCase() }}</AppButton>
            </template>
        </PageHeader>

        <FilterBar
            :filters="filters"
            :filter-fields="filterFields"
            :title-field="module.title_field"
            @apply="applyFilters"
        />

        <BulkActionBar
            :count="selected.length"
            :can-manage="abilities.manage"
            :can-delete="abilities.delete"
            :trashed-view="trashedView"
            @action="bulkAction"
            @clear="selected = []"
        />

        <AdminDataTable
            v-model:selected="selected"
            :items="items.data"
            :columns="columns"
            :selectable="abilities.manage || abilities.delete"
            :empty-title="`No ${module.label.toLowerCase()} found`"
        >
            <template #actions="{ item }">
                <Link
                    :href="route(`admin.${module.key}.show`, item.id)"
                    class="inline-flex min-h-[44px] items-center px-2 font-semibold text-primary hover:text-primary-dark"
                >
                    View
                </Link>
                <template v-if="!item.deleted_at">
                    <Link
                        v-if="abilities.manage"
                        :href="route(`admin.${module.key}.edit`, item.id)"
                        class="inline-flex min-h-[44px] items-center px-2 font-semibold text-primary hover:text-primary-dark"
                    >
                        Edit
                    </Link>
                    <button
                        v-if="abilities.manage" type="button"
                        class="inline-flex min-h-[44px] items-center px-2 font-semibold text-heading hover:text-primary"
                        @click="toggleItem(item)"
                    >
                        {{ item.is_active ? 'Deactivate' : 'Activate' }}
                    </button>
                    <button
                        v-if="abilities.delete" type="button"
                        class="inline-flex min-h-[44px] items-center px-2 font-semibold text-red-600 hover:text-red-700"
                        @click="deleteItem(item)"
                    >
                        Delete
                    </button>
                </template>
                <template v-else>
                    <button
                        v-if="abilities.delete" type="button"
                        class="inline-flex min-h-[44px] items-center px-2 font-semibold text-primary hover:text-primary-dark"
                        @click="restoreItem(item)"
                    >
                        Restore
                    </button>
                    <button
                        v-if="abilities.forceDelete" type="button"
                        class="inline-flex min-h-[44px] items-center px-2 font-semibold text-red-600 hover:text-red-700"
                        @click="forceDeleteItem(item)"
                    >
                        Delete permanently
                    </button>
                </template>
            </template>
            <template v-if="items.data.length" #footer>
                <AppPagination :links="items.links" />
            </template>
        </AdminDataTable>

        <ConfirmModal
            v-model="confirm.open"
            :title="confirm.title"
            :message="confirm.message"
            :confirm-label="confirm.label"
            :danger="confirm.danger"
            @confirm="runConfirm"
        />
    </AdminLayout>
</template>
