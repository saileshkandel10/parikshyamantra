<script setup>
import { inject, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
const props = defineProps({ menus: Array, pages: Array });
const route = inject('route');
const editingId = ref(null);
const blank = () => ({ navigation_menu_id: props.menus[0]?.id || '', parent_id: '', label_en: '', label_ne: '',
    url: '', page_id: '', icon: '', sort_order: '', is_active: true, target: '_self', visibility: 'all' });
const form = useForm(blank());
function edit(menu, item) { editingId.value = item.id;
    Object.assign(form, { ...blank(), ...item, navigation_menu_id: menu.id,
        parent_id: item.parent_id ?? '', page_id: item.page_id ?? '', url: item.url ?? '', label_ne: item.label_ne ?? '' });
    window.scrollTo({ top: 0, behavior: 'smooth' }); }
function cancel() { editingId.value = null; Object.assign(form, blank()); }
function submit() {
    if (editingId.value) form.post(route('admin.content.menus.items.update', editingId.value), { preserveScroll: true, onSuccess: cancel });
    else form.post(route('admin.content.menus.items.store'), { preserveScroll: true, onSuccess: cancel });
}
function move(item, direction) { router.post(route('admin.content.menus.items.move', item.id), { direction }, { preserveScroll: true }); }
function destroy(item) { if (confirm(`Delete menu item "${item.label_en}"?`))
    router.delete(route('admin.content.menus.items.destroy', item.id), { preserveScroll: true }); }
const inputCls = 'min-h-[44px] w-full rounded-xl border border-line bg-white px-3.5 text-[15px] text-heading';
</script>
<template>
    <Head title="Navigation menus" />
    <AdminLayout>
        <PageHeader title="Navigation menus" subtitle="Header, footer and mobile menus shown on the public site." />
        <div class="grid gap-5 lg:grid-cols-[1fr_360px]">
            <div class="space-y-5">
                <AppCard v-for="menu in menus" :key="menu.id">
                    <h2 class="mb-3 text-lg capitalize">{{ menu.location }} menu</h2>
                    <ul class="divide-y divide-line">
                        <li v-for="item in menu.items" :key="item.id" class="flex flex-wrap items-center gap-2 py-2"
                            :class="item.parent_id ? 'pl-6' : ''">
                            <span class="font-semibold text-heading">{{ item.label_en }}</span>
                            <span class="text-[13px]">{{ item.page_id ? 'page' : item.url }}</span>
                            <AppBadge v-if="!item.is_active" variant="neutral">Inactive</AppBadge>
                            <AppBadge v-if="item.visibility !== 'all'" variant="neutral" class="capitalize">{{ item.visibility }}</AppBadge>
                            <span class="ml-auto flex gap-1">
                                <button type="button" class="min-h-[36px] px-2 text-sm font-semibold text-primary" aria-label="Move up" @click="move(item, 'up')">↑</button>
                                <button type="button" class="min-h-[36px] px-2 text-sm font-semibold text-primary" aria-label="Move down" @click="move(item, 'down')">↓</button>
                                <button type="button" class="min-h-[36px] px-2 text-sm font-semibold text-primary" @click="edit(menu, item)">Edit</button>
                                <button type="button" class="min-h-[36px] px-2 text-sm font-semibold text-red-600" @click="destroy(item)">Delete</button>
                            </span>
                        </li>
                    </ul>
                </AppCard>
            </div>
            <AppCard class="h-fit">
                <h2 class="mb-4 text-lg">{{ editingId ? 'Edit menu item' : 'Add menu item' }}</h2>
                <form class="space-y-3" @submit.prevent="submit">
                    <label class="block text-sm font-semibold text-heading">Menu
                        <select v-model="form.navigation_menu_id" :class="inputCls">
                            <option v-for="m in menus" :key="m.id" :value="m.id">{{ m.location }}</option>
                        </select></label>
                    <label class="block text-sm font-semibold text-heading">Label (EN) *
                        <input v-model="form.label_en" required :class="inputCls" /></label>
                    <label class="block text-sm font-semibold text-heading">Label (NE)
                        <input v-model="form.label_ne" :class="inputCls" /></label>
                    <label class="block text-sm font-semibold text-heading">URL (internal path or https://)
                        <input v-model="form.url" placeholder="/blog" :class="inputCls" /></label>
                    <p v-if="form.errors.url" class="text-[13px] font-medium text-red-600">{{ form.errors.url }}</p>
                    <label class="block text-sm font-semibold text-heading">Or CMS page
                        <select v-model="form.page_id" :class="inputCls">
                            <option value="">None</option>
                            <option v-for="p in pages" :key="p.id" :value="p.id">{{ p.title_en }}</option>
                        </select></label>
                    <label class="block text-sm font-semibold text-heading">Visibility
                        <select v-model="form.visibility" :class="inputCls">
                            <option value="all">Everyone</option><option value="guest">Guests only</option><option value="auth">Logged in only</option>
                        </select></label>
                    <label class="block text-sm font-semibold text-heading">Target
                        <select v-model="form.target" :class="inputCls">
                            <option value="_self">Same tab</option><option value="_blank">New tab</option>
                        </select></label>
                    <label class="flex min-h-[44px] items-center gap-2 text-[15px]">
                        <input v-model="form.is_active" type="checkbox" class="h-5 w-5 accent-[#5A4BDA]" /> Active</label>
                    <div class="flex gap-2">
                        <AppButton type="submit" :loading="form.processing">{{ editingId ? 'Save item' : 'Add item' }}</AppButton>
                        <AppButton v-if="editingId" variant="outline" @click="cancel">Cancel</AppButton>
                    </div>
                </form>
            </AppCard>
        </div>
    </AdminLayout>
</template>
