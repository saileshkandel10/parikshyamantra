<script setup>
import { inject } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import TeacherLayout from '@/Layouts/TeacherLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppCard from '@/Components/AppCard.vue';
import AppButton from '@/Components/AppButton.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppInput from '@/Components/AppInput.vue';
import AppTextarea from '@/Components/AppTextarea.vue';
const props = defineProps({ profile: { type: Object, default: null }, subjects: Array, categories: Array, roles: Array });
const route = inject('route');
const p = props.profile ?? {};
const form = useForm({
    headline_en: p.headline_en ?? '', headline_ne: p.headline_ne ?? '',
    bio_en: p.bio_en ?? '', bio_ne: p.bio_ne ?? '',
    qualification: p.qualification ?? '', experience_years: p.experience_years ?? '',
    intro_video_url: p.intro_video_url ?? '', slug: p.slug ?? '',
    is_public: !!p.is_public,
    social_links: p.social_links ?? {},
    subject_ids: (p.subjects ?? []).map(s => s.id),
    category_ids: (p.categories ?? []).map(c => c.id),
});
function toggle(list, id) {
    const i = form[list].indexOf(id);
    if (i >= 0) form[list].splice(i, 1); else form[list].push(id);
}
function submit() { form.patch(route('teacher.profile.update'), { preserveScroll: true }); }
</script>
<template>
    <Head title="Teacher profile" />
    <TeacherLayout>
        <PageHeader title="Teacher profile" subtitle="Your professional profile and specializations. Verified, public profiles are visible to students.">
            <template #actions>
                <AppButton v-if="profile?.slug && profile?.is_verified && profile?.is_public" variant="outline"
                    :href="route('public.teachers.show', profile.slug)">View public profile</AppButton>
            </template>
        </PageHeader>
        <div class="mb-5 flex flex-wrap gap-2">
            <AppBadge class="capitalize">{{ (profile?.teacher_type ?? 'teacher').replaceAll('_',' ') }}</AppBadge>
            <AppBadge :variant="profile?.is_verified ? 'success' : 'neutral'" class="capitalize">
                {{ profile?.verification_status ?? 'pending' }}</AppBadge>
            <AppBadge v-for="r in roles" :key="r" variant="neutral">{{ r }}</AppBadge>
        </div>
        <form class="space-y-5" @submit.prevent="submit">
            <AppCard><div class="grid gap-4 md:grid-cols-2">
                <AppInput v-model="form.headline_en" label="Headline (English)" :error="form.errors.headline_en" />
                <AppInput v-model="form.headline_ne" label="Headline (Nepali)" />
                <AppTextarea v-model="form.bio_en" label="Bio (English)" />
                <AppTextarea v-model="form.bio_ne" label="Bio (Nepali)" />
                <AppInput v-model="form.qualification" label="Qualification" />
                <AppInput v-model="form.experience_years" type="number" min="0" label="Experience (years)" />
                <AppInput v-model="form.intro_video_url" label="Intro video (YouTube/Vimeo)" :error="form.errors.intro_video_url" />
                <AppInput v-model="form.slug" label="Public URL slug" :error="form.errors.slug" />
                <AppInput v-model="form.social_links.facebook" label="Facebook URL" />
                <AppInput v-model="form.social_links.youtube" label="YouTube URL" />
                <label class="flex min-h-[44px] items-center gap-2 text-sm font-medium text-heading">
                    <input v-model="form.is_public" type="checkbox" class="h-5 w-5 accent-[var(--primary)]" />
                    Public profile (visible when verified)
                </label>
            </div></AppCard>
            <AppCard>
                <h3 class="mb-3">Specializations — subjects</h3>
                <div class="flex flex-wrap gap-2">
                    <button v-for="s in subjects" :key="s.id" type="button"
                        class="min-h-[40px] rounded-full border px-4 text-sm font-medium"
                        :class="form.subject_ids.includes(s.id) ? 'border-primary bg-primary text-white' : 'border-line bg-white text-heading'"
                        @click="toggle('subject_ids', s.id)">{{ s.name_en }}</button>
                    <p v-if="!subjects.length" class="text-sm">No subjects in the directory yet.</p>
                </div>
                <h3 class="mb-3 mt-6">Specializations — examination categories</h3>
                <div class="flex flex-wrap gap-2">
                    <button v-for="c in categories" :key="c.id" type="button"
                        class="min-h-[40px] rounded-full border px-4 text-sm font-medium"
                        :class="form.category_ids.includes(c.id) ? 'border-primary bg-primary text-white' : 'border-line bg-white text-heading'"
                        @click="toggle('category_ids', c.id)">{{ c.name_en }}</button>
                </div>
            </AppCard>
            <AppButton type="submit" :loading="form.processing">Save profile</AppButton>
        </form>
    </TeacherLayout>
</template>
