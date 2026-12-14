<script setup>
import { inject, reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
import AppSelect from '@/Components/AppSelect.vue';
const props = defineProps({ teachers: Object, filters: Object });
const route = inject('route');
const type = ref(props.filters.teacher_type ?? '');
const verification = ref(props.filters.verification_status ?? '');
const drafts = reactive({});
for (const t of props.teachers.data)
    drafts[t.id] = { teacher_type: t.teacher_type, verification_status: t.verification_status, is_public: t.is_public };
function apply() {
    router.get(route('admin.teachers.index'),
        { teacher_type: type.value || undefined, verification_status: verification.value || undefined },
        { preserveState: true, replace: true });
}
function save(t) {
    router.patch(route('admin.teachers.update', t.id), drafts[t.id], { preserveScroll: true });
}
const typeOptions = [
    { value: 'internal', label: 'Internal teacher' }, { value: 'external', label: 'External teacher' },
    { value: 'guest', label: 'Guest teacher' }, { value: 'assistant', label: 'Assistant teacher' },
    { value: 'academic_reviewer', label: 'Academic reviewer' }];
const verificationOptions = ['pending','verified','rejected','suspended']
    .map(v => ({ value: v, label: v[0].toUpperCase() + v.slice(1) }));
</script>
<template>
    <Head title="Teachers" />
    <AdminLayout>
        <PageHeader title="Teachers" subtitle="Verification, teacher type and public-profile control. Type changes sync the matching role (audited)." />
        <form class="mb-5 grid items-end gap-3 sm:grid-cols-[1fr_1fr_auto]" @submit.prevent="apply">
            <AppSelect v-model="type" label="Teacher type" :options="[{value:'',label:'All types'}, ...typeOptions]" />
            <AppSelect v-model="verification" label="Verification" :options="[{value:'',label:'All'}, ...verificationOptions]" />
            <AppButton type="submit" variant="outline">Filter</AppButton>
        </form>
        <AppEmptyState v-if="!teachers.data.length" title="No teachers found" />
        <div v-else class="space-y-4">
            <AppCard v-for="t in teachers.data" :key="t.id">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-semibold text-heading">{{ t.user?.name }}</p>
                        <p class="text-sm">{{ t.user?.email }}<span v-if="t.headline_en"> · {{ t.headline_en }}</span></p>
                        <div v-if="t.specializations.length" class="mt-2 flex flex-wrap gap-1.5">
                            <AppBadge v-for="(s, i) in t.specializations" :key="i">{{ s }}</AppBadge>
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <AppBadge class="capitalize">{{ t.teacher_type.replaceAll('_',' ') }}</AppBadge>
                        <AppBadge :variant="t.verification_status === 'verified' ? 'success' : 'neutral'" class="capitalize">
                            {{ t.verification_status }}</AppBadge>
                    </div>
                </div>
                <div class="mt-4 grid items-end gap-3 md:grid-cols-[1fr_1fr_auto_auto]">
                    <AppSelect v-model="drafts[t.id].teacher_type" label="Type" :options="typeOptions" />
                    <AppSelect v-model="drafts[t.id].verification_status" label="Verification" :options="verificationOptions" />
                    <label class="flex min-h-[44px] items-center gap-2 text-sm font-medium text-heading">
                        <input v-model="drafts[t.id].is_public" type="checkbox" class="h-5 w-5" /> Public</label>
                    <AppButton size="sm" @click="save(t)">Save</AppButton>
                </div>
            </AppCard>
        </div>
        <AppPagination :links="teachers.links" class="mt-5" />
    </AdminLayout>
</template>
