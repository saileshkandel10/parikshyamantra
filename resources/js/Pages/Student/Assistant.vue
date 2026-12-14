<script setup>
import { inject, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import StudentLayout from '@/Layouts/StudentLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';

const props = defineProps({
    mode: String, modeLabel: String, disclaimer: String,
    conversations: { type: Array, default: () => [] },
    conversation: { type: Object, default: null },
    context: { type: Object, default: () => ({}) },
});
const route = inject('route');
const form = useForm({ message: '', conversation_id: props.conversation?.id ?? null });
const suggestions = ['What are my weak topics?', 'What should I revise today?', 'Help me plan my study', 'How is my progress?'];
function send(text) {
    if (text) form.message = text;
    if (!form.message.trim()) return;
    form.conversation_id = props.conversation?.id ?? null;
    form.post(route('student.assistant.send'), { onSuccess: () => form.reset('message') });
}
</script>
<template>
    <Head title="Study assistant" />
    <StudentLayout>
        <PageHeader title="Study assistant" :subtitle="modeLabel" />
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
            {{ disclaimer }} The assistant cannot help with questions from an exam currently in progress.
        </div>
        <div class="grid gap-5 lg:grid-cols-[260px_1fr]">
            <AppCard>
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="font-semibold text-heading">Conversations</h3>
                    <AppButton size="sm" variant="outline" @click="router.post(route('student.assistant.new'))">New</AppButton>
                </div>
                <ul class="space-y-1 text-sm">
                    <li v-for="c in conversations" :key="c.id">
                        <Link :href="route('student.assistant', { conversation: c.id })"
                            class="block truncate rounded-lg px-2 py-1.5"
                            :class="conversation?.id === c.id ? 'bg-primary-light/50 font-semibold text-heading' : 'text-body'">
                            {{ c.title || 'Conversation' }}</Link>
                    </li>
                    <li v-if="!conversations.length" class="text-body">No conversations yet.</li>
                </ul>
                <div class="mt-5 border-t border-line pt-4 text-sm">
                    <h4 class="mb-2 font-semibold text-heading">Your context</h4>
                    <p v-if="context.goals?.length">Goal: {{ context.goals[0].label }}</p>
                    <p>Tests attempted: {{ context.tests_attempted }} · Avg: {{ context.average_score ?? '—' }}%</p>
                    <p>Study streak: {{ context.study_streak }} days</p>
                    <p v-if="context.weak_topics?.length" class="mt-2">Weakest: {{ context.weak_topics[0].label }} ({{ context.weak_topics[0].accuracy }}%)</p>
                    <p v-if="context.has_active_attempt" class="mt-2 font-semibold text-red-600">An exam attempt is in progress.</p>
                </div>
            </AppCard>

            <AppCard>
                <div class="flex max-h-[55vh] min-h-[240px] flex-col gap-3 overflow-y-auto pr-1">
                    <template v-if="conversation?.messages?.length">
                        <div v-for="m in conversation.messages" :key="m.id"
                            class="max-w-[88%] whitespace-pre-wrap rounded-2xl px-4 py-3 text-sm"
                            :class="m.role === 'user' ? 'self-end bg-primary text-white' : 'self-start bg-surface text-heading'">
                            <AppBadge v-if="m.role === 'assistant'" :variant="m.mode === 'ai' ? 'primary' : 'neutral'" class="mb-1">
                                {{ m.mode === 'ai' ? 'AI' : 'Basic mode' }}</AppBadge>
                            <p>{{ m.content }}</p>
                        </div>
                    </template>
                    <div v-else class="text-sm text-body">
                        <p>Ask about weak topics, revision, planning or progress. Try:</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button v-for="s in suggestions" :key="s" class="rounded-full bg-surface px-3 py-1.5 font-medium text-heading" @click="send(s)">{{ s }}</button>
                        </div>
                    </div>
                </div>
                <form class="mt-4 flex gap-2" @submit.prevent="send()">
                    <input v-model="form.message" type="text" maxlength="4000" placeholder="Ask your study assistant… (English or नेपाली)"
                        class="min-w-0 flex-1 rounded-xl border border-line px-4 py-2.5 text-sm" />
                    <AppButton type="submit" :loading="form.processing">Send</AppButton>
                </form>
                <p v-if="form.errors.message" class="mt-2 text-sm text-red-600">{{ form.errors.message }}</p>
            </AppCard>
        </div>
    </StudentLayout>
</template>
