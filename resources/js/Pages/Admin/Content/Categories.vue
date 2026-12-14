<script setup>
import { inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
const props = defineProps({ articleCategories: Array, resourceCategories: Array });
const route = inject('route');
const kind = ref('article'); const editingId = ref(null);
const form = useForm({ name_en: '', name_ne: '', parent_id: '', sort_order: 0, is_active: true });
function edit(k, c) { kind.value = k; editingId.value = c.id;
    Object.assign(form, { name_en: c.name_en, name_ne: c.name_ne || '', parent_id: c.parent_id ?? '',
        sort_order: c.sort_order, is_active: !!c.is_active }); }
function cancel() { editingId.value = null; form.reset(); }
function submit() {
    if (editingId.value) form.post(route('admin.content.categories.update', [kind.value, editingId.value]), { preserveScroll: true, onSuccess: cancel });
    else form.post(route('admin.content.categories.store', kind.value), { preserveScroll: true, onSuccess: cancel });
}
function destroy(k, c) { if (confirm(`Delete category "${c.name_en}"?`))
    router.delete(route('admin.content.categories.destroy', [k, c.id]), { preserveScroll: true }); }
const inputCls = 'min-h-[44px] w-full rounded-xl border border-line bg-white px-3.5 text-[15px] text-heading';
</script>
<template>
    <Head title="Content categories" />
    <AdminLayout>
        <PageHeader title="Content categories" subtitle="Article categories and resource categories (tree)." />
        <div class="grid gap-5 lg:grid-cols-[1fr_360px]">
            <div class="space-y-5">
                <AppCard>
                    <h2 class="mb-3 text-lg">Article categories</h2>
                    <ul class="divide-y divide-line">
                        <li v-for="c in articleCategories" :key="c.id" class="flex items-center gap-2 py-2">
                            <span class="font-semibold text-heading">{{ c.name_en }}</span><span class="text-[13px]">/{{ c.slug }}</span>
                            <span class="ml-auto flex gap-2">
                                <button type="button" class="text-sm font-semibold text-primary" @click="edit('article', c)">Edit</button>
                                <button type="button" class="text-sm font-semibold text-red-600" @click="destroy('article', c)">Delete</button>
                            </span></li>
                    </ul>
                </AppCard>
                <AppCard>
                    <h2 class="mb-3 text-lg">Resource categories</h2>
                    <ul class="divide-y divide-line">
                        <li v-for="c in resourceCategories" :key="c.id" class="flex items-center gap-2 py-2" :class="c.parent_id ? 'pl-6' : ''">
                            <span class="font-semibold text-heading">{{ c.name_en }}</span><span class="text-[13px]">/{{ c.slug }}</span>
                            <span class="ml-auto flex gap-2">
                                <button type="button" class="text-sm font-semibold text-primary" @click="edit('resource', c)">Edit</button>
                                <button type="button" class="text-sm font-semibold text-red-600" @click="destroy('resource', c)">Delete</button>
                            </span></li>
                    </ul>
                </AppCard>
            </div>
            <AppCard class="h-fit">
                <h2 class="mb-4 text-lg">{{ editingId ? 'Edit category' : 'Add category' }}</h2>
                <form class="space-y-3" @submit.prevent="submit">
                    <label class="block text-sm font-semibold text-heading">Kind
                        <select v-model="kind" :class="inputCls"><option value="article">Article</option><option value="resource">Resource</option></select></label>
                    <label class="block text-sm font-semibold text-heading">Name (EN) *
                        <input v-model="form.name_en" required :class="inputCls" /></label>
                    <label class="block text-sm font-semibold text-heading">Name (NE)
                        <input v-model="form.name_ne" :class="inputCls" /></label>
                    <label v-if="kind === 'resource'" class="block text-sm font-semibold text-heading">Parent category
                        <select v-model="form.parent_id" :class="inputCls">
                            <option value="">None (top level)</option>
                            <option v-for="c in resourceCategories" :key="c.id" :value="c.id">{{ c.name_en }}</option>
                        </select></label>
                    <label class="block text-sm font-semibold text-heading">Sort order
                        <input v-model="form.sort_order" type="number" min="0" :class="inputCls" /></label>
                    <label class="flex min-h-[44px] items-center gap-2"><input v-model="form.is_active" type="checkbox" class="h-5 w-5 accent-[#5A4BDA]" /> Active</label>
                    <div class="flex gap-2">
                        <AppButton type="submit" :loading="form.processing">{{ editingId ? 'Save' : 'Add category' }}</AppButton>
                        <AppButton v-if="editingId" variant="outline" @click="cancel">Cancel</AppButton>
                    </div>
                </form>
            </AppCard>
        </div>
    </AdminLayout>
</template>
