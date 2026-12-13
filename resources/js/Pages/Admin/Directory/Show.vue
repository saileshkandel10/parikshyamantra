<script setup>
import { inject, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import SyllabusSubjectsManager from '@/Components/SyllabusSubjectsManager.vue';

const props = defineProps({
    module: { type: Object, required: true },
    record: { type: Object, required: true },
    details: { type: Array, default: () => [] },
    sections: { type: Array, default: () => [] },
    syllabusSubjects: { type: Object, default: null },
    abilities: { type: Object, default: () => ({}) },
});

const route = inject('route');
const confirm = ref({ open: false, title: '', message: '', label: 'Confirm', danger: false, run: null });

function ask(config) {
    confirm.value = { open: true, danger: false, ...config };
}
function runConfirm() {
    confirm.value.open = false;
    confirm.value.run?.();
}
function deleteRecord() {
    ask({
        title: `Move ${props.module.singular.toLowerCase()} to trash?`,
        message: `“${props.record.title_en}” will be soft-deleted and hidden from the public directory. You can restore it from the trash filter.`,
        label: 'Move to trash',
        danger: true,
        run: () => router.delete(route(`admin.${props.module.key}.destroy`, props.record.id)),
    });
}
function forceDeleteRecord() {
    ask({
        title: 'Permanently delete?',
        message: `“${props.record.title_en}” will be permanently deleted. This cannot be undone, and it is blocked while related records still reference it.`,
        label: 'Delete permanently',
        danger: true,
        run: () => router.delete(route(`admin.${props.module.key}.force-destroy`, props.record.id)),
    });
}
function restoreRecord() {
    router.post(route(`admin.${props.module.key}.restore`, props.record.id), {}, { preserveScroll: true });
}
function toggleRecord() {
    router.post(route(`admin.${props.module.key}.toggle`, props.record.id), {}, { preserveScroll: true });
}
function publishVersion() {
    ask({
        title: 'Publish syllabus version?',
        message: 'This version becomes published, active and the current version for its examination/level (the previous current version is unset). It will appear in the public directory.',
        label: 'Publish',
        run: () => router.post(route('admin.syllabus-versions.publish', props.record.id), {}, { preserveScroll: true }),
    });
}
</script>

<template>
    <Head :title="record.title_en" />

    <AdminLayout>
        <PageHeader :title="record.title_en" :subtitle="`${record.title_ne} · ${module.singular}`">
            <template #actions>
                <StatusBadge :active="record.is_active" :deleted="Boolean(record.deleted_at)" />
                <AppButton variant="outline" :href="route(`admin.${module.key}.index`)">Back to list</AppButton>
                <template v-if="!record.deleted_at">
                    <AppButton
                        v-if="module.key === 'syllabus-versions' && abilities.manage"
                        variant="accent"
                        @click="publishVersion"
                    >
                        Publish &amp; set current
                    </AppButton>
                    <AppButton v-if="abilities.manage" :href="route(`admin.${module.key}.edit`, record.id)">Edit</AppButton>
                    <AppButton v-if="abilities.manage" variant="outline" @click="toggleRecord">
                        {{ record.is_active ? 'Deactivate' : 'Activate' }}
                    </AppButton>
                    <AppButton v-if="abilities.delete" variant="outline" @click="deleteRecord">Delete</AppButton>
                </template>
                <template v-else>
                    <AppButton v-if="abilities.delete" @click="restoreRecord">Restore</AppButton>
                    <AppButton v-if="abilities.forceDelete" variant="accent" @click="forceDeleteRecord">
                        Delete permanently
                    </AppButton>
                </template>
            </template>
        </PageHeader>

        <AppCard class="mb-6">
            <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                <div v-for="detail in details" :key="detail.label">
                    <dt class="text-[13px] font-semibold uppercase tracking-wide text-body">{{ detail.label }}</dt>
                    <dd class="mt-1 text-[15px] font-medium text-heading">
                        <a
                            v-if="detail.url"
                            :href="detail.url" target="_blank" rel="noopener"
                            class="break-all text-primary hover:text-primary-dark"
                        >
                            {{ detail.value }}
                        </a>
                        <span v-else class="whitespace-pre-line">{{ detail.value ?? '—' }}</span>
                    </dd>
                </div>
            </dl>
        </AppCard>

        <AppCard v-if="syllabusSubjects" class="mb-6">
            <SyllabusSubjectsManager
                :version-id="record.id"
                :attached="syllabusSubjects.attached"
                :available="syllabusSubjects.available"
                :can-manage="abilities.manage && !record.deleted_at"
            />
        </AppCard>

        <div v-if="sections.length" class="grid gap-6 lg:grid-cols-2">
            <AppCard v-for="section in sections" :key="section.label">
                <h3 class="mb-4">{{ section.label }}</h3>
                <AppEmptyState
                    v-if="section.items.length === 0"
                    :title="`No ${section.label.toLowerCase()} yet`"
                    description="Related records will appear here once created."
                />
                <ul v-else class="divide-y divide-line">
                    <li v-for="item in section.items" :key="item.id" class="flex items-center justify-between gap-3 py-2.5">
                        <span class="min-w-0">
                            <Link :href="item.href" class="block truncate font-semibold text-heading hover:text-primary">
                                {{ item.title_en }}
                            </Link>
                            <span class="block truncate text-[13px]">{{ item.title_ne }}</span>
                        </span>
                        <StatusBadge :active="item.is_active" :deleted="item.deleted" />
                    </li>
                </ul>
            </AppCard>
        </div>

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
