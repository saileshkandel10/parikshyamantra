<script setup>
import { computed } from 'vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import StatusBadge from '@/Components/StatusBadge.vue';

const props = defineProps({
    items: { type: Array, required: true },
    columns: { type: Array, default: () => [] },
    selected: { type: Array, default: () => [] },
    selectable: { type: Boolean, default: true },
    emptyTitle: { type: String, default: 'No records found' },
    emptyDescription: { type: String, default: 'Try adjusting the search or filters, or create the first record.' },
});
const emit = defineEmits(['update:selected']);

const allSelected = computed(() => props.items.length > 0 && props.items.every((i) => props.selected.includes(i.id)));

function toggleAll(event) {
    emit('update:selected', event.target.checked ? props.items.map((i) => i.id) : []);
}
function metaValue(item, key) {
    return item.meta?.find((m) => m.key === key)?.value ?? null;
}
function toggleOne(id, event) {
    emit('update:selected', event.target.checked
        ? [...props.selected, id]
        : props.selected.filter((selectedId) => selectedId !== id));
}
</script>

<template>
    <div class="overflow-hidden rounded-2xl border border-line bg-white shadow-[0_1px_3px_rgba(27,33,36,0.05)]">
        <AppEmptyState v-if="items.length === 0" :title="emptyTitle" :description="emptyDescription" />
        <div v-else class="overflow-x-auto">
            <table class="w-full min-w-[820px] text-left text-sm">
                <thead>
                    <tr class="border-b border-line bg-surface text-[12px] uppercase tracking-wide">
                        <th v-if="selectable" class="w-12 px-4 py-3.5">
                            <input type="checkbox" class="h-5 w-5 accent-[#5A4BDA]" :checked="allSelected" aria-label="Select all rows" @change="toggleAll" />
                        </th>
                        <th class="px-4 py-3.5 font-bold">Name</th>
                        <th v-for="column in columns" :key="column.key" class="px-4 py-3.5 font-bold">{{ column.label }}</th>
                        <th class="px-4 py-3.5 font-bold">Status</th>
                        <th class="px-4 py-3.5 text-right font-bold"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    <tr v-for="item in items" :key="item.id" :class="item.deleted_at ? 'opacity-60' : ''">
                        <td v-if="selectable" class="px-4 py-3">
                            <input
                                type="checkbox" class="h-5 w-5 accent-[#5A4BDA]"
                                :checked="selected.includes(item.id)"
                                :aria-label="`Select ${item.title_en}`"
                                @change="toggleOne(item.id, $event)"
                            />
                        </td>
                        <td class="px-4 py-3">
                            <p class="font-semibold text-heading">{{ item.title_en }}</p>
                            <p class="text-[13px]">{{ item.title_ne }}</p>
                            <p v-if="item.child_count > 0" class="text-[12px] text-body">{{ item.child_count }} related record(s)</p>
                        </td>
                        <td v-for="column in columns" :key="column.key" class="px-4 py-3">
                            <span v-if="metaValue(item, column.key)" :class="column.badge ? 'rounded-full bg-primary-light/50 px-2.5 py-1 text-[12px] font-semibold text-primary-dark' : ''">
                                {{ metaValue(item, column.key) }}
                            </span>
                            <span v-else class="text-body">—</span>
                        </td>
                        <td class="px-4 py-3">
                            <StatusBadge :active="item.is_active" :deleted="Boolean(item.deleted_at)" />
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap items-center justify-end gap-1">
                                <slot name="actions" :item="item" />
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-if="$slots.footer" class="border-t border-line px-5 py-4">
            <slot name="footer" />
        </div>
    </div>
</template>

