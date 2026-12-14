<script setup>
import { inject } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
const props = defineProps({ type: String, label: String, item: Object, fields: Array, options: Object, revisions: { type: Array, default: () => [] } });
const route = inject('route');
const blank = {};
for (const f of props.fields) blank[f.name] = f.type === 'checkbox' ? false : (f.type === 'file' ? null : '');
const form = useForm({ ...blank, ...(props.item || {}) });
for (const f of props.fields) {
    if (f.type === 'file') form[f.name] = null;
    if (f.type === 'datetime' && form[f.name]) form[f.name] = String(form[f.name]).slice(0, 16);
    if (f.type === 'date' && form[f.name]) form[f.name] = String(form[f.name]).slice(0, 10);
    if (form[f.name] === null || form[f.name] === undefined) form[f.name] = f.type === 'checkbox' ? false : '';
}
function fieldOptions(f) {
    if (f.options_from) return [{ value: '', label: 'None' }, ...(props.options[f.options_from] || [])];
    return (f.options || []).map((o) => ({ value: o, label: String(o).replace(/_/g, ' ') }));
}
function submit() {
    const opts = { forceFormData: true };
    if (props.item) form.post(route('admin.content.update', [props.type, props.item.id]), opts);
    else form.post(route('admin.content.store', props.type), opts);
}
const inputCls = 'min-h-[44px] w-full rounded-xl border border-line bg-white px-3.5 text-[15px] text-heading focus:border-primary focus:outline-primary';
</script>
<template>
    <Head :title="`${item ? 'Edit' : 'New'} ${label}`" />
    <AdminLayout>
        <PageHeader :title="`${item ? 'Edit' : 'New'} ${label}`"
            :subtitle="item ? `Status: ${item.status}` : 'Saved as draft, then submit for review.'" />
        <div class="grid gap-5 lg:grid-cols-[1fr_320px]">
            <AppCard>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                    <div v-for="f in fields" :key="f.name"
                        :class="['textarea'].includes(f.type) || f.name.includes('title') || f.name.includes('body') ? 'sm:col-span-2' : ''">
                        <label class="mb-1.5 block text-sm font-semibold text-heading">
                            {{ f.label }}<span v-if="f.required" class="text-accent"> *</span>
                        </label>
                        <textarea v-if="f.type === 'textarea'" v-model="form[f.name]" rows="5" :class="inputCls" />
                        <select v-else-if="f.type === 'select'" v-model="form[f.name]" :class="inputCls">
                            <option v-for="o in fieldOptions(f)" :key="o.value" :value="o.value">{{ o.label }}</option>
                        </select>
                        <label v-else-if="f.type === 'checkbox'" class="flex min-h-[44px] items-center gap-2 text-[15px]">
                            <input v-model="form[f.name]" type="checkbox" class="h-5 w-5 accent-[#5A4BDA]" /> {{ f.label }}
                        </label>
                        <input v-else-if="f.type === 'file'" type="file" :class="inputCls"
                            @input="form[f.name] = $event.target.files[0]" />
                        <input v-else v-model="form[f.name]" :type="f.type === 'datetime' ? 'datetime-local' : f.type" :class="inputCls" />
                        <p v-if="form.errors[f.name]" class="mt-1 text-[13px] font-medium text-red-600">{{ form.errors[f.name] }}</p>
                    </div>
                    <div class="flex gap-2 sm:col-span-2">
                        <AppButton type="submit" :loading="form.processing">{{ item ? 'Save' : 'Create draft' }}</AppButton>
                        <AppButton variant="outline" :href="route('admin.content.index', type)">Back</AppButton>
                    </div>
                </form>
            </AppCard>
            <AppCard v-if="revisions.length" class="h-fit">
                <h2 class="mb-3 text-lg">Revisions</h2>
                <ul class="space-y-2 text-sm">
                    <li v-for="r in revisions" :key="r.id" class="border-b border-line pb-2">
                        <span class="font-semibold capitalize">{{ r.action.replace('_', ' ') }}</span>
                        <span v-if="r.status_from"> {{ r.status_from }} → {{ r.status_to }}</span>
                        <span class="block text-[12px]">{{ new Date(r.created_at).toLocaleString('en-GB') }}</span>
                        <span v-if="r.comment" class="block italic">{{ r.comment }}</span>
                    </li>
                </ul>
            </AppCard>
        </div>
    </AdminLayout>
</template>
