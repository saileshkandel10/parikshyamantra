<script setup>
import { Head } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import StatCard from '@/Components/StatCard.vue';

defineProps({ institution: { type: Object, required: true } });
</script>

<template>
    <Head :title="institution.name" />
    <PublicLayout>
        <div class="mx-auto max-w-5xl px-4 py-10 sm:py-14">
            <div class="flex flex-wrap items-start gap-5">
                <img v-if="institution.logo_path" :src="`/storage/${institution.logo_path}`"
                    :alt="`${institution.name} logo`" class="h-20 w-20 rounded-2xl border border-line object-cover">
                <div class="min-w-0">
                    <AppBadge variant="success">Verified institution</AppBadge>
                    <h1 class="mt-2">{{ institution.name }}</h1>
                    <p class="mt-1 text-sm text-body">
                        <span class="capitalize">{{ institution.type }}</span>
                        <span v-if="institution.district"> · {{ institution.district }}</span>
                        <span v-if="institution.province">, {{ institution.province }}</span>
                        <span v-if="institution.established_year_bs"> · Established {{ institution.established_year_bs }} BS</span>
                    </p>
                </div>
            </div>

            <img v-if="institution.cover_path" :src="`/storage/${institution.cover_path}`"
                :alt="`${institution.name} cover`" class="mt-6 h-56 w-full rounded-2xl border border-line object-cover sm:h-72">

            <p v-if="institution.description_en" class="mt-6 whitespace-pre-line">{{ institution.description_en }}</p>
            <p v-if="institution.description_ne" class="mt-3 whitespace-pre-line">{{ institution.description_ne }}</p>

            <div class="mt-8 grid grid-cols-2 gap-4">
                <StatCard label="Published courses" :value="institution.published_courses" />
                <StatCard label="Published tests" :value="institution.published_tests" />
            </div>

            <AppCard v-if="institution.courses.length" class="mt-6">
                <template #header><h3>Courses</h3></template>
                <ul class="divide-y divide-line">
                    <li v-for="course in institution.courses" :key="course.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div>
                            <p class="text-sm font-semibold text-heading">{{ course.title_en }}</p>
                            <p v-if="course.title_ne" class="text-sm text-body">{{ course.title_ne }}</p>
                        </div>
                        <AppBadge variant="neutral" class="capitalize">
                            {{ course.access_type }}{{ Number(course.price) > 0 ? ` · NPR ${Number(course.price).toLocaleString('en-IN')}` : '' }}
                        </AppBadge>
                    </li>
                </ul>
            </AppCard>

            <AppCard class="mt-6">
                <template #header><h3>Contact</h3></template>
                <ul class="space-y-2 text-sm text-body">
                    <li v-if="institution.address">{{ institution.address }}<span v-if="institution.district">, {{ institution.district }}</span></li>
                    <li v-if="institution.email"><a :href="`mailto:${institution.email}`" class="font-semibold text-primary">{{ institution.email }}</a></li>
                    <li v-if="institution.phone"><a :href="`tel:${institution.phone}`" class="font-semibold text-primary">{{ institution.phone }}</a></li>
                    <li v-if="institution.website"><a :href="institution.website" target="_blank" rel="noopener" class="font-semibold text-primary">{{ institution.website }}</a></li>
                    <li v-if="!institution.address && !institution.email && !institution.phone && !institution.website">
                        Contact details are not published yet.
                    </li>
                </ul>
            </AppCard>
        </div>
    </PublicLayout>
</template>
