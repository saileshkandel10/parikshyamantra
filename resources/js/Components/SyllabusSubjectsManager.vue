<script setup>
import { inject, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppInput from '@/Components/AppInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import StatusBadge from '@/Components/StatusBadge.vue';

/** Attach subjects with marks to a syllabus version; edit/detach inline. */
const props = defineProps({
    versionId: { type: Number, required: true },
    attached: { type: Array, default: () => [] },
    available: { type: Array, default: () => [] },
    canManage: { type: Boolean, default: false },
});

const route = inject('route');

const attachForm = useForm({
    subject_id: '',
    full_marks: '',
    pass_marks: '',
    weightage: '',
    sort_order: 0,
});

const editing = ref(null); // subject id being edited
const editForm = useForm({ full_marks: '', pass_marks: '', weightage: '', sort_order: 0 });
const detachTarget = ref(null);
const detachOpen = ref(false);

function attach() {
    attachForm.post(route('admin.syllabus-versions.subjects.store', props.versionId), {
        preserveScroll: true,
        onSuccess: () => attachForm.reset(),
    });
}
function startEdit(subject) {
    editing.value = subject.id;
    editForm.full_marks = subject.full_marks ?? '';
    editForm.pass_marks = subject.pass_marks ?? '';
    editForm.weightage = subject.weightage ?? '';
    editForm.sort_order = subject.sort_order ?? 0;
    editForm.clearErrors();
}
function saveEdit(subject) {
    editForm.put(route('admin.syllabus-versions.subjects.update', [props.versionId, subject.id]), {
        preserveScroll: true,
        onSuccess: () => { editing.value = null; },
    });
}
function confirmDetach() {
    router.delete(route('admin.syllabus-versions.subjects.destroy', [props.versionId, detachTarget.value.id]), {
        preserveScroll: true,
        onSuccess: () => { detachOpen.value = false; detachTarget.value = null; },
    });
}
</script>

<template>
    <div>
        <h3 class="mb-1">Subjects &amp; marks</h3>
        <p class="mb-4 text-sm">Subjects attached to this syllabus version, with full/pass marks and weightage.</p>

        <AppEmptyState
            v-if="attached.length === 0"
            title="No subjects attached yet"
            description="Attach subjects below so students can see the subject-wise marks structure."
        />
        <div v-else class="overflow-x-auto rounded-2xl border border-line">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead>
                    <tr class="border-b border-line bg-surface text-[12px] uppercase tracking-wide">
                        <th class="px-4 py-3 font-bold">Subject</th>
                        <th class="px-4 py-3 font-bold">Full marks</th>
                        <th class="px-4 py-3 font-bold">Pass marks</th>
                        <th class="px-4 py-3 font-bold">Weightage %</th>
                        <th class="px-4 py-3 font-bold">Order</th>
                        <th v-if="canManage" class="px-4 py-3 text-right font-bold"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    <tr v-for="subject in attached" :key="subject.id">
                        <td class="px-4 py-3">
                            <p class="font-semibold text-heading">{{ subject.name_en }}</p>
                            <p class="text-[13px]">{{ subject.name_ne }}</p>
                            <StatusBadge :active="subject.is_active" :deleted="subject.deleted" class="mt-1" />
                        </td>
                        <template v-if="editing === subject.id">
                            <td class="px-4 py-3"><AppInput v-model="editForm.full_marks" type="number" :error="editForm.errors.full_marks" /></td>
                            <td class="px-4 py-3"><AppInput v-model="editForm.pass_marks" type="number" :error="editForm.errors.pass_marks" /></td>
                            <td class="px-4 py-3"><AppInput v-model="editForm.weightage" type="number" :error="editForm.errors.weightage" /></td>
                            <td class="px-4 py-3"><AppInput v-model="editForm.sort_order" type="number" :error="editForm.errors.sort_order" /></td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-1">
                                    <AppButton size="sm" :loading="editForm.processing" @click="saveEdit(subject)">Save</AppButton>
                                    <AppButton size="sm" variant="ghost" @click="editing = null">Cancel</AppButton>
                                </div>
                            </td>
                        </template>
                        <template v-else>
                            <td class="px-4 py-3">{{ subject.full_marks ?? '—' }}</td>
                            <td class="px-4 py-3">{{ subject.pass_marks ?? '—' }}</td>
                            <td class="px-4 py-3">{{ subject.weightage ?? '—' }}</td>
                            <td class="px-4 py-3">{{ subject.sort_order }}</td>
                            <td v-if="canManage" class="px-4 py-3">
                                <div class="flex justify-end gap-1">
                                    <AppButton size="sm" variant="ghost" @click="startEdit(subject)">Edit marks</AppButton>
                                    <AppButton size="sm" variant="ghost" @click="detachTarget = subject; detachOpen = true">Detach</AppButton>
                                </div>
                            </td>
                        </template>
                    </tr>
                </tbody>
            </table>
        </div>

        <form v-if="canManage" class="mt-5 grid gap-4 rounded-2xl border border-line bg-surface p-4 sm:grid-cols-2 xl:grid-cols-6" @submit.prevent="attach">
            <AppSelect
                v-model="attachForm.subject_id" label="Subject" :options="available"
                :error="attachForm.errors.subject_id" required class="xl:col-span-2"
            >
                <option value="" disabled>Select subject…</option>
            </AppSelect>
            <AppInput v-model="attachForm.full_marks" label="Full marks" type="number" :error="attachForm.errors.full_marks" />
            <AppInput v-model="attachForm.pass_marks" label="Pass marks" type="number" :error="attachForm.errors.pass_marks" />
            <AppInput v-model="attachForm.weightage" label="Weightage %" type="number" :error="attachForm.errors.weightage" />
            <div class="flex items-end">
                <AppButton type="submit" :loading="attachForm.processing" :disabled="available.length === 0">Attach subject</AppButton>
            </div>
            <p v-if="available.length === 0" class="text-[13px] sm:col-span-2 xl:col-span-6">
                No unattached subjects available — create subjects in the Subjects module first.
            </p>
        </form>

        <ConfirmModal
            v-model="detachOpen"
            title="Detach subject?"
            :message="`Remove “${detachTarget?.name_en ?? ''}” from this syllabus version? The subject itself is not deleted.`"
            confirm-label="Detach"
            danger
            @confirm="confirmDetach"
        />
    </div>
</template>
