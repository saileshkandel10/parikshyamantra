<script setup>
import { computed, inject } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppAlert from '@/Components/AppAlert.vue';

const props = defineProps({
    portal: { type: String, required: true },
    columns: { type: Array, default: () => [] },
    report: { type: Object, default: null },
    xlsxAvailable: { type: Boolean, default: false },
});
const route = inject('route');
const Layout = computed(() => (props.portal === 'teacher' ? TeacherLayout : AdminLayout));
const form = useForm({ file: null });
function submit() {
    form.post(route(`${props.portal}.questions.import.store`), { forceFormData: true, preserveScroll: true });
}
</script>

<template>
    <Head title="Import questions" />
    <component :is="Layout">
        <PageHeader title="Import questions" subtitle="Imported questions become your drafts. Duplicates and invalid rows are skipped and reported — subjects/topics must already exist (by slug)." />
        <div class="grid gap-5 lg:grid-cols-2">
            <AppCard>
                <template #header><h3>Upload CSV{{ xlsxAvailable ? ' or XLSX' : '' }}</h3></template>
                <AppAlert v-if="!xlsxAvailable" variant="warning" class="mb-4">
                    XLSX import needs the PHP zip extension (available in production builds). On this server, please upload CSV.
                </AppAlert>
                <form class="grid gap-4" @submit.prevent="submit">
                    <label class="block text-sm font-semibold text-heading">File
                        <input type="file" accept=".csv,.txt,.xlsx" class="mt-1 block w-full text-sm"
                            @change="form.file = $event.target.files[0]" />
                    </label>
                    <p v-if="form.errors.file" class="text-sm font-semibold text-red-600">{{ form.errors.file }}</p>
                    <div class="flex flex-wrap gap-2">
                        <AppButton type="submit" :loading="form.processing" :disabled="!form.file">Import</AppButton>
                        <AppButton variant="outline" :href="route(`${portal}.questions.import.template`)">Download CSV template</AppButton>
                        <AppButton variant="ghost" :href="route(`${portal}.questions.index`)">Back to questions</AppButton>
                    </div>
                </form>
                <div v-if="report" class="mt-5">
                    <AppAlert variant="success">Imported {{ report.imported }}, skipped {{ report.skipped }}.</AppAlert>
                    <ul v-if="report.errors?.length" class="mt-3 grid gap-1 text-sm">
                        <li v-for="(error, i) in report.errors" :key="i" class="rounded-xl bg-surface px-3 py-2">
                            Row {{ error.row }}: {{ error.message }}
                        </li>
                    </ul>
                </div>
            </AppCard>
            <AppCard>
                <template #header><h3>Columns</h3></template>
                <p class="mb-3 text-sm">correct_options uses 1-based option numbers, e.g. <code>1</code> or <code>1,3</code>.
                    Matching left/right and tags are pipe-separated (<code>a|b|c</code>).</p>
                <div class="flex flex-wrap gap-1.5">
                    <code v-for="column in columns" :key="column" class="rounded-lg bg-surface px-2 py-1 text-[12px]">{{ column }}</code>
                </div>
            </AppCard>
        </div>
    </component>
</template>
