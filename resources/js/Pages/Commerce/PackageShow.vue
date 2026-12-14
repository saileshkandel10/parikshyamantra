<script setup>
import { inject } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
const props = defineProps({ package: Object, loggedIn: Boolean });
const route = inject('route');
const fmt = (n) => 'NPR ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
const add = () => props.loggedIn
    ? router.post(route('student.cart.add'), { type: 'package', id: props.package.id })
    : router.visit(route('login'));
</script>
<template>
    <Head :title="package.title_en" />
    <PublicLayout>
        <div class="mx-auto max-w-3xl px-4 py-8">
            <AppCard>
                <AppBadge class="mb-2 capitalize">{{ package.type.replace('_', ' ') }}</AppBadge>
                <h1 class="text-2xl font-bold text-heading">{{ package.title_en }}</h1>
                <p>{{ package.title_ne }}</p>
                <p v-if="package.description_en" class="mt-3">{{ package.description_en }}</p>
                <h2 class="mb-2 mt-6 font-bold text-heading">Included</h2>
                <ul class="space-y-1"><li v-for="i in package.items" :key="i.type + i.id">• {{ i.title }}</li></ul>
                <p v-if="package.validity_days" class="mt-3 text-sm">Access for {{ package.validity_days }} days after payment verification.</p>
                <p class="mb-4 mt-6 text-xl font-bold text-heading">{{ fmt(package.price) }}</p>
                <AppButton v-if="!package.owned" @click="add">Add to cart</AppButton>
                <AppBadge v-else>Already owned</AppBadge>
            </AppCard>
        </div>
    </PublicLayout>
</template>
