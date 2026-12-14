<script setup>
import { inject } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppAlert from '@/Components/AppAlert.vue';
const props = defineProps({ mail: Object, sms: Object, emailLogs: Array, smsLogs: Array,
    broadcasts: Array, roles: Array, organizations: Array, myPhoneVerified: Boolean, myPhone: String });
const route = inject('route');
const form = useForm({ segment_type: 'all', segment_value: '', category: 'notices', title: '', message: '', url: '', channels: ['in_app'] });
function broadcast() { form.post(route('admin.communication.broadcast'), { preserveScroll: true, onSuccess: () => form.reset('title', 'message', 'url') }); }
const inputCls = 'min-h-[44px] w-full rounded-xl border border-line bg-white px-3.5 text-[15px] text-heading';
</script>
<template>
    <Head title="Communication" />
    <AdminLayout>
        <PageHeader title="Communication" subtitle="Email, SMS and broadcast notifications." />
        <div class="grid gap-5 lg:grid-cols-2">
            <AppCard>
                <h2 class="text-lg">Email</h2>
                <p class="mt-2 text-sm">Driver: <strong>{{ mail.driver }}</strong> · From: {{ mail.from_name }} &lt;{{ mail.from_address }}&gt;</p>
                <AppAlert v-if="!mail.configured" variant="warning" class="mt-3" title="SMTP not configured">
                    Mail uses the log driver. Set MAIL_* environment variables to send real email.
                </AppAlert>
                <AppButton class="mt-4" @click="router.post(route('admin.communication.test-email'), {}, { preserveScroll: true })">
                    Send test email to me</AppButton>
                <h3 class="mb-2 mt-6">Recent email logs</h3>
                <ul class="space-y-1 text-[13px]">
                    <li v-for="l in emailLogs" :key="l.id">{{ l.template }} → {{ l.to_address }}
                        <AppBadge variant="neutral">{{ l.status }}</AppBadge></li>
                    <li v-if="!emailLogs.length">No emails logged yet.</li>
                </ul>
            </AppCard>
            <AppCard>
                <h2 class="text-lg">SMS</h2>
                <p class="mt-2 text-sm">Configured driver: <strong>{{ sms.configured_driver }}</strong> ·
                    Active: <strong>{{ sms.active_provider }}</strong></p>
                <p class="text-sm">Sparrow: {{ sms.sparrow_configured ? 'configured' : 'not configured' }} ·
                    Aakash: {{ sms.aakash_configured ? 'configured' : 'not configured' }}</p>
                <AppAlert v-if="sms.active_provider === 'log'" variant="warning" class="mt-3" title="SMS log driver">
                    Set SMS_DRIVER=sparrow|aakash with provider credentials to send real SMS.
                </AppAlert>
                <AppButton class="mt-4" :disabled="!myPhoneVerified"
                    @click="router.post(route('admin.communication.test-sms'), {}, { preserveScroll: true })">
                    Send test SMS to my verified phone</AppButton>
                <p v-if="!myPhoneVerified" class="mt-2 text-[13px]">Verify your mobile number in your profile first.</p>
                <h3 class="mb-2 mt-6">Recent SMS logs</h3>
                <ul class="space-y-1 text-[13px]">
                    <li v-for="l in smsLogs" :key="l.id">{{ l.provider }} → {{ l.to_masked }}
                        <AppBadge variant="neutral">{{ l.status }}</AppBadge></li>
                    <li v-if="!smsLogs.length">No SMS logged yet.</li>
                </ul>
            </AppCard>
            <AppCard class="lg:col-span-2">
                <h2 class="text-lg">Broadcast</h2>
                <p class="mt-1 text-sm">Send to a segment. Each user's notification preferences are respected.</p>
                <form class="mt-4 grid gap-3 sm:grid-cols-2" @submit.prevent="broadcast">
                    <label class="block text-sm font-semibold text-heading">Segment
                        <select v-model="form.segment_type" :class="inputCls">
                            <option value="all">All users</option><option value="role">Role</option><option value="organization">Organization</option>
                        </select></label>
                    <label v-if="form.segment_type === 'role'" class="block text-sm font-semibold text-heading">Role
                        <select v-model="form.segment_value" :class="inputCls">
                            <option value="">Choose role</option><option v-for="r in roles" :key="r" :value="r">{{ r }}</option>
                        </select></label>
                    <label v-else-if="form.segment_type === 'organization'" class="block text-sm font-semibold text-heading">Organization
                        <select v-model="form.segment_value" :class="inputCls">
                            <option value="">Choose organization</option>
                            <option v-for="o in organizations" :key="o.id" :value="o.id">{{ o.name }}</option>
                        </select></label>
                    <label class="block text-sm font-semibold text-heading">Category
                        <select v-model="form.category" :class="inputCls">
                            <option v-for="c in ['exams','results','courses','orders','notices','subscription','system']" :key="c" :value="c">{{ c }}</option>
                        </select></label>
                    <label class="block text-sm font-semibold text-heading">Title *
                        <input v-model="form.title" required :class="inputCls" /></label>
                    <label class="block text-sm font-semibold text-heading sm:col-span-2">Message *
                        <textarea v-model="form.message" required rows="3" :class="inputCls" /></label>
                    <label class="block text-sm font-semibold text-heading">Link URL
                        <input v-model="form.url" placeholder="/notices" :class="inputCls" /></label>
                    <div class="flex items-center gap-4">
                        <label v-for="ch in ['in_app','email','sms']" :key="ch" class="flex items-center gap-2 text-sm capitalize">
                            <input v-model="form.channels" type="checkbox" :value="ch" class="h-5 w-5 accent-[#5A4BDA]" /> {{ ch.replace('_', '-') }}
                        </label>
                    </div>
                    <div><AppButton type="submit" :loading="form.processing">Send broadcast</AppButton></div>
                </form>
                <h3 class="mb-2 mt-6">Recent broadcasts</h3>
                <ul class="space-y-1 text-[13px]">
                    <li v-for="b in broadcasts" :key="b.id">{{ b.title }} — {{ b.segment_type }}
                        <AppBadge variant="neutral">{{ b.status }}</AppBadge> {{ b.recipients_count }} recipients</li>
                    <li v-if="!broadcasts.length">No broadcasts yet.</li>
                </ul>
            </AppCard>
        </div>
    </AdminLayout>
</template>
