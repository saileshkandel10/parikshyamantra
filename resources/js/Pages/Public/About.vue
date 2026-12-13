<script setup>
import { Head } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppAlert from '@/Components/AppAlert.vue';

const model = [
    { title: 'Platform teachers', text: 'ParikshyaMantra’s own internal teachers create flagship preparation programs.' },
    { title: 'Verified external teachers', text: 'Independent teachers join after verification and teach their own students.' },
    { title: 'Students', text: 'Individual learners prepare with courses, mock exams and progress tracking.' },
    { title: 'Institutions & consultancies', text: 'Organizations run their own exams and programs with isolated data.' },
    { title: 'Central administration', text: 'The platform team controls publication quality and financial rules.' },
];
</script>

<template>
    <Head title="About" />

    <PublicLayout>
        <section class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
            <h1>About ParikshyaMantra</h1>
            <p class="mt-4 max-w-3xl">
                ParikshyaMantra (परीक्षा मन्त्र) is a comprehensive online examination and learning management
                platform for Nepal — covering government and Loksewa, banking, security, teaching, health,
                NGO/INGO, private-sector, entrance, school and professional examinations.
            </p>
            <p class="mt-3 max-w-3xl">
                It is a hybrid education marketplace: platform-owned teachers, external verified teachers,
                individual students, and educational institutions or consultancies, all under centralized
                platform administration — in English and Nepali Unicode.
            </p>

            <h2 class="mt-12">How the platform is organized</h2>
            <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <AppCard v-for="item in model" :key="item.title">
                    <h3>{{ item.title }}</h3>
                    <p class="mt-2 text-sm">{{ item.text }}</p>
                </AppCard>
            </div>

            <AppAlert variant="info" title="Now onboarding" class="mt-10">
                Student accounts are open, and teacher and institution applications are reviewed by our team.
                Examinations and courses arrive in upcoming phases.
            </AppAlert>

            <div class="mt-8">
                <AppButton href="/" variant="primary">Back to home</AppButton>
            </div>
        </section>
    </PublicLayout>
</template>
