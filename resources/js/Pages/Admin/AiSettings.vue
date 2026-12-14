<script setup>
import { inject } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import StatCard from '@/Components/StatCard.vue';

const props = defineProps({ status: Object, features: Object, daily_limit: Number, usage_today: Number, usage_by_feature: Array });
const route = inject('route');
const form = useForm({ features: { ...props.features }, daily_limit: props.daily_limit });
const labels = { assistant: 'AI study assistant', question_generation: 'Draft question generation',
    explanations: 'Answer explanations', summarization: 'Notes summarization', planner: 'Study planner' };
</script>
<template>
    <Head title="AI settings" />
    <AdminLayout>
        <PageHeader title="AI settings" subtitle="Central control for AI features, limits and usage." />
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <StatCard label="Mode" :value="status.configured ? 'Full AI' : 'Basic mode'" :note="status.mode_label" />
            <StatCard label="Provider / model" :value="status.model" :note="status.base_url" />
            <StatCard label="API key" :value="status.key_masked ?? 'Not configured'" note="Set AI_API_KEY in environment" />
            <StatCard label="Usage today" :value="usage_today" note="All users, all features" />
        </div>
        <AppCard class="mt-6">
            <form class="space-y-4" @submit.prevent="form.post(route('admin.ai-settings.update'))">
                <h2 class="text-xl">Feature toggles</h2>
                <label v-for="(label, key) in labels" :key="key" class="flex items-center justify-between gap-3 rounded-xl bg-surface p-3 text-sm">
                    <span class="font-medium text-heading">{{ label }}</span>
                    <input v-model="form.features[key]" type="checkbox" class="h-5 w-5" />
                </label>
                <label class="block text-sm">Daily per-user AI limit
                    <input v-model.number="form.daily_limit" type="number" min="1" max="10000"
                        class="mt-1 w-40 rounded-xl border border-line px-3 py-2.5" /></label>
                <AppButton type="submit" :loading="form.processing">Save AI settings</AppButton>
            </form>
        </AppCard>
        <AppCard class="mt-6">
            <h2 class="mb-3 text-xl">Usage (30 days)</h2>
            <p v-if="!usage_by_feature.length" class="text-sm">No AI usage yet. Prompt content is never stored — only a hash, feature, tokens estimate and latency.</p>
            <ul v-else class="space-y-2 text-sm">
                <li v-for="u in usage_by_feature" :key="u.feature" class="flex justify-between">
                    <span class="capitalize">{{ u.feature.replaceAll('_', ' ') }}</span>
                    <span>{{ u.c }} calls · ~{{ u.tokens ?? 0 }} tokens</span></li>
            </ul>
            <div class="mt-5 rounded-xl bg-surface p-4 text-sm">
                <h3 class="mb-1 font-semibold text-heading">Connect full AI</h3>
                <p>Set <code>AI_API_KEY</code> (and optionally <code>AI_BASE_URL</code> / <code>AI_MODEL</code> for OpenAI-compatible providers like OpenRouter) in the server environment, then redeploy. Until then, basic mode stays clearly labeled.</p>
            </div>
        </AppCard>
    </AdminLayout>
</template>
