<script setup>
import { inject, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import AppBadge from '@/Components/AppBadge.vue';

const props = defineProps({ plans: { type: Array, default: () => [] } });
const route = inject('route');
const editing = ref(null);

const form = useForm({
    name_en: '', name_ne: '', slug: '', price: 0, duration_days: 365,
    student_limit: '', teacher_limit: '', features_text: '', is_active: true, sort_order: 0,
});
function reset() { editing.value = null; form.reset(); form.duration_days = 365; form.is_active = true; }
function edit(plan) {
    editing.value = plan.id;
    form.name_en = plan.name_en; form.name_ne = plan.name_ne ?? ''; form.slug = plan.slug;
    form.price = plan.price; form.duration_days = plan.duration_days;
    form.student_limit = plan.student_limit ?? ''; form.teacher_limit = plan.teacher_limit ?? '';
    form.features_text = (plan.features ?? []).join('\n');
    form.is_active = !!plan.is_active; form.sort_order = plan.sort_order;
}
function submit() {
    form.transform((data) => ({
        ...data,
        student_limit: data.student_limit === '' ? null : Number(data.student_limit),
        teacher_limit: data.teacher_limit === '' ? null : Number(data.teacher_limit),
        features: data.features_text.split('\n').map((f) => f.trim()).filter(Boolean),
        features_text: undefined,
    }));
    const url = editing.value
        ? route('admin.subscription-plans.update', editing.value)
        : route('admin.subscription-plans.store');
    form[editing.value ? 'patch' : 'post'](url, { preserveScroll: true, onSuccess: reset });
}
const money = (v) => `NPR ${Number(v).toLocaleString('en-IN')}`;
</script>

<template>
    <Head title="Subscription plans" />
    <AdminLayout>
        <PageHeader title="Subscription plans" subtitle="Illustrative plans — edit prices and limits to match your business rules." />

        <AppCard class="mb-6">
            <template #header><h3>{{ editing ? 'Edit plan' : 'New plan' }}</h3></template>
            <form class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="submit">
                <AppInput v-model="form.name_en" label="Name (English)" required :error="form.errors.name_en" />
                <AppInput v-model="form.name_ne" label="Name (Nepali)" :error="form.errors.name_ne" />
                <AppInput v-model="form.slug" label="Slug" :error="form.errors.slug" />
                <AppInput v-model="form.price" label="Price (NPR)" type="number" required :error="form.errors.price" />
                <AppInput v-model="form.duration_days" label="Duration (days)" type="number" required :error="form.errors.duration_days" />
                <AppInput v-model="form.sort_order" label="Sort order" type="number" :error="form.errors.sort_order" />
                <AppInput v-model="form.student_limit" label="Student limit (blank = unlimited)" type="number" :error="form.errors.student_limit" />
                <AppInput v-model="form.teacher_limit" label="Teacher limit (blank = unlimited)" type="number" :error="form.errors.teacher_limit" />
                <label class="flex min-h-[44px] items-end gap-2 pb-2 text-sm font-medium text-heading">
                    <input v-model="form.is_active" type="checkbox" class="h-5 w-5 text-primary"> Active
                </label>
                <div class="sm:col-span-2 lg:col-span-3">
                    <label class="mb-1 block text-sm font-semibold text-heading" for="features">Features (one per line)</label>
                    <textarea id="features" v-model="form.features_text" rows="3"
                        class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm" />
                </div>
                <div class="flex gap-2">
                    <AppButton type="submit" :loading="form.processing">{{ editing ? 'Save plan' : 'Create plan' }}</AppButton>
                    <AppButton v-if="editing" variant="ghost" @click="reset">Cancel</AppButton>
                </div>
            </form>
        </AppCard>

        <div class="grid gap-4 md:grid-cols-3">
            <AppCard v-for="plan in plans" :key="plan.id">
                <div class="flex items-start justify-between gap-3">
                    <h3>{{ plan.name_en }}</h3>
                    <AppBadge :variant="plan.is_active ? 'success' : 'neutral'">{{ plan.is_active ? 'Active' : 'Inactive' }}</AppBadge>
                </div>
                <p class="mt-2 text-[24px] font-bold leading-none text-heading">{{ money(plan.price) }}</p>
                <p class="mt-1 text-sm text-body">per {{ plan.duration_days }} days · {{ plan.subscriptions_count }} subscriptions</p>
                <ul class="mt-3 space-y-1 text-sm text-body">
                    <li>{{ plan.student_limit ? `Up to ${plan.student_limit} students` : 'Unlimited students' }}</li>
                    <li>{{ plan.teacher_limit ? `Up to ${plan.teacher_limit} teachers` : 'Unlimited teachers' }}</li>
                    <li v-for="(feature, i) in plan.features ?? []" :key="i">{{ feature }}</li>
                </ul>
                <AppButton class="mt-4" size="sm" variant="outline" @click="edit(plan)">Edit</AppButton>
            </AppCard>
        </div>
    </AdminLayout>
</template>
