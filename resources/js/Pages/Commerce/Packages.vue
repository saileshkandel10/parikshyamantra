<script setup>
import { inject } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
const props = defineProps({ packages: Array, plans: Array, loggedIn: Boolean, cartCount: Number });
const route = inject('route');
const fmt = (n) => 'NPR ' + Number(n ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
const add = (type, id) => props.loggedIn
    ? router.post(route('student.cart.add'), { type, id })
    : router.visit(route('login'));
</script>
<template>
    <Head title="Packages & subscriptions" />
    <PublicLayout>
        <div class="mx-auto max-w-6xl px-4 py-8">
            <PageHeader title="Packages & subscriptions"
                subtitle="Test packages, material packages, course bundles and all-access subscriptions. Pay by bank / eSewa / Khalti transfer and upload proof — access activates after verification." />
            <div v-if="loggedIn && cartCount" class="mb-4 text-right">
                <AppButton :href="route('student.cart')" variant="accent">View cart ({{ cartCount }})</AppButton>
            </div>
            <h2 class="mb-3 text-lg font-bold text-heading">Packages</h2>
            <AppEmptyState v-if="!packages.length" title="No packages published yet"
                description="Packages will appear here when published by the academic team." />
            <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <AppCard v-for="p in packages" :key="p.id" class="flex flex-col">
                    <AppBadge class="mb-2 w-fit capitalize">{{ p.type.replace('_', ' ') }}</AppBadge>
                    <h3 class="font-bold text-heading">{{ p.title_en }}</h3>
                    <p class="text-sm">{{ p.title_ne }}</p>
                    <p v-if="p.description_en" class="mt-2 line-clamp-3 text-sm">{{ p.description_en }}</p>
                    <ul class="mt-3 space-y-1 text-sm">
                        <li v-for="i in p.items" :key="i.type + i.id">• {{ i.title }}</li>
                    </ul>
                    <p v-if="p.validity_days" class="mt-2 text-[13px]">Access for {{ p.validity_days }} days</p>
                    <div class="mt-auto pt-4">
                        <p class="mb-3 text-lg font-bold text-heading">{{ fmt(p.price) }}
                            <span v-if="p.compare_price" class="text-sm font-normal line-through">{{ fmt(p.compare_price) }}</span></p>
                        <AppButton v-if="!p.owned" class="w-full" @click="add('package', p.id)">Add to cart</AppButton>
                        <AppBadge v-else>Already owned</AppBadge>
                    </div>
                </AppCard>
            </div>
            <h2 class="mb-3 mt-10 text-lg font-bold text-heading">Student subscriptions</h2>
            <AppEmptyState v-if="!plans.length" title="No subscription plans yet"
                description="All-access plans will appear here when configured by admin." />
            <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <AppCard v-for="p in plans" :key="p.id" class="flex flex-col">
                    <h3 class="font-bold text-heading">{{ p.name_en }}</h3>
                    <p class="text-sm">{{ p.name_ne }} · {{ p.duration_days }} days</p>
                    <ul class="mt-3 space-y-1 text-sm">
                        <li v-if="p.features?.all_courses">• All paid courses</li>
                        <li v-if="p.features?.all_tests">• All paid tests</li>
                        <li v-if="p.features?.all_materials">• All paid study materials</li>
                    </ul>
                    <div class="mt-auto pt-4">
                        <p class="mb-3 text-lg font-bold text-heading">{{ fmt(p.price) }}</p>
                        <AppButton class="w-full" @click="add('student_subscription', p.id)">Subscribe / renew</AppButton>
                    </div>
                </AppCard>
            </div>
        </div>
    </PublicLayout>
</template>
