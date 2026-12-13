<script setup>
import { inject } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';

defineProps({
    examination: { type: Object, required: true },
    syllabusVersions: { type: Array, default: () => [] },
});
const route = inject('route');
</script>

<template>
    <Head :title="examination.name_en">
        <meta name="description" :content="examination.description_en || `${examination.name_en} — levels, positions and published syllabus on ParikshyaMantra.`" />
    </Head>

    <PublicLayout>
        <section class="border-b border-line bg-surface">
            <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                <nav class="mb-3 text-sm font-medium" aria-label="Breadcrumb">
                    <Link :href="route('public.examinations.index')" class="text-primary hover:text-primary-dark">Examinations</Link>
                    <template v-if="examination.category">
                        <span class="mx-1.5">/</span>
                        <Link :href="route('public.examinations.category', examination.category.slug)" class="text-primary hover:text-primary-dark">
                            {{ examination.category.name_en }}
                        </Link>
                    </template>
                    <span class="mx-1.5">/</span>
                    <span class="text-heading">{{ examination.name_en }}</span>
                </nav>
                <h1>{{ examination.name_en }}</h1>
                <p class="mt-1 text-lg">{{ examination.name_ne }}</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <AppBadge v-if="examination.code">{{ examination.code }}</AppBadge>
                    <AppBadge v-if="examination.mode" variant="secondary" class="capitalize">{{ examination.mode }}</AppBadge>
                    <AppBadge v-if="examination.organization" variant="neutral">
                        {{ examination.organization.name_en }}
                    </AppBadge>
                </div>
                <p v-if="examination.description_en" class="mt-4 max-w-3xl text-base">{{ examination.description_en }}</p>
                <p v-if="examination.description_ne" class="mt-2 max-w-3xl text-base">{{ examination.description_ne }}</p>
                <p v-if="examination.organization?.website" class="mt-3 text-sm">
                    Conducting body website:
                    <a :href="examination.organization.website" target="_blank" rel="noopener" class="font-semibold text-primary hover:text-primary-dark">
                        {{ examination.organization.website }}
                    </a>
                </p>
            </div>
        </section>

        <section class="mx-auto grid w-full max-w-7xl gap-8 px-4 py-10 sm:px-6 lg:grid-cols-[1fr_360px] lg:px-8">
            <div class="min-w-0 space-y-8">
                <div>
                    <h2 class="mb-4">Published syllabus</h2>
                    <AppEmptyState
                        v-if="syllabusVersions.length === 0"
                        title="Syllabus not published yet"
                        description="The current published syllabus for this examination will appear here once administrators publish it from official sources."
                    />
                    <AppCard v-for="(version, vIndex) in syllabusVersions" :key="vIndex" class="mb-6">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3>{{ version.title_en }}</h3>
                                <p class="text-sm">{{ version.title_ne }}</p>
                            </div>
                            <AppBadge>Version {{ version.version_label }}</AppBadge>
                        </div>
                        <p v-if="version.level" class="mt-2 text-sm">
                            For <strong class="text-heading">{{ version.level.name_en }}</strong>
                            ({{ version.level.name_ne }})
                        </p>
                        <p v-if="version.effective_from_bs || version.effective_from_ad" class="mt-1 text-sm">
                            Effective from
                            <span v-if="version.effective_from_bs">{{ version.effective_from_bs }} BS</span>
                            <span v-if="version.effective_from_ad"> · {{ version.effective_from_ad }} AD</span>
                        </p>
                        <p v-if="version.description_en" class="mt-3 text-sm">{{ version.description_en }}</p>

                        <div v-if="version.subjects.length" class="mt-5 overflow-x-auto rounded-2xl border border-line">
                            <table class="w-full min-w-[560px] text-left text-sm">
                                <thead>
                                    <tr class="border-b border-line bg-surface text-[12px] uppercase tracking-wide">
                                        <th class="px-4 py-3 font-bold">Subject</th>
                                        <th class="px-4 py-3 font-bold">Full marks</th>
                                        <th class="px-4 py-3 font-bold">Pass marks</th>
                                        <th class="px-4 py-3 font-bold">Weightage</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    <tr v-for="subject in version.subjects" :key="subject.name_en">
                                        <td class="px-4 py-3">
                                            <span class="font-semibold text-heading">{{ subject.name_en }}</span>
                                            <span class="block text-[13px]">{{ subject.name_ne }}</span>
                                        </td>
                                        <td class="px-4 py-3">{{ subject.full_marks ?? '—' }}</td>
                                        <td class="px-4 py-3">{{ subject.pass_marks ?? '—' }}</td>
                                        <td class="px-4 py-3">{{ subject.weightage !== null ? `${subject.weightage}%` : '—' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div v-if="version.items.length" class="mt-5">
                            <h4 class="mb-2">Syllabus outline</h4>
                            <SyllabusOutline :items="version.items" />
                        </div>

                        <div v-if="version.references.length" class="mt-5">
                            <h4 class="mb-2">Official references</h4>
                            <ReferenceList :references="version.references" />
                        </div>
                    </AppCard>
                </div>
            </div>

            <aside class="space-y-6">
                <AppCard>
                    <h3 class="mb-4">Levels &amp; positions</h3>
                    <AppEmptyState
                        v-if="examination.levels.length === 0"
                        title="No levels published"
                        description="Levels and positions will appear here once published."
                    />
                    <ul v-else class="space-y-4">
                        <li v-for="level in examination.levels" :key="level.name_en" class="border-b border-line pb-3 last:border-0 last:pb-0">
                            <p class="font-semibold text-heading">{{ level.name_en }}</p>
                            <p class="text-sm">{{ level.name_ne }}</p>
                            <div class="mt-1.5 flex flex-wrap gap-1.5">
                                <AppBadge class="capitalize">{{ level.type }}</AppBadge>
                                <AppBadge v-if="level.code" variant="neutral">{{ level.code }}</AppBadge>
                            </div>
                            <p v-if="level.qualification_en" class="mt-2 text-sm">
                                Qualification: {{ level.qualification_en }}
                            </p>
                        </li>
                    </ul>
                </AppCard>

                <AppCard v-if="examination.references.length">
                    <h3 class="mb-4">Official references</h3>
                    <ReferenceList :references="examination.references" />
                </AppCard>
            </aside>
        </section>
    </PublicLayout>
</template>

<script>
import { defineComponent, h } from 'vue';

const SyllabusOutline = defineComponent({
    name: 'SyllabusOutline',
    props: { items: { type: Array, required: true }, depth: { type: Number, default: 0 } },
    setup(props) {
        return () => h('ul', { class: props.depth === 0 ? 'space-y-2' : 'ml-5 mt-1.5 space-y-1.5 border-l border-line pl-4' },
            props.items.map((item) => h('li', { key: item.title_en }, [
                h('p', { class: 'text-sm' }, [
                    h('span', { class: 'font-semibold text-heading' }, item.title_en),
                    h('span', { class: 'text-body' }, ` · ${item.title_ne}`),
                    item.marks !== null ? h('span', { class: 'ml-2 rounded-full bg-accent/10 px-2 py-0.5 text-[12px] font-semibold text-accent' }, `${item.marks} marks`) : null,
                ]),
                item.subject || item.topic
                    ? h('p', { class: 'text-[13px]' }, [item.subject, item.topic, item.subtopic].filter(Boolean).join(' › '))
                    : null,
                item.description_en ? h('p', { class: 'text-[13px]' }, item.description_en) : null,
                item.children?.length ? h(SyllabusOutline, { items: item.children, depth: props.depth + 1 }) : null,
            ])));
    },
});

const ReferenceList = defineComponent({
    name: 'ReferenceList',
    props: { references: { type: Array, required: true } },
    setup(props) {
        return () => h('ul', { class: 'space-y-3' }, props.references.map((ref) => h('li', { key: ref.title_en }, [
            h('p', { class: 'text-sm font-semibold text-heading' }, ref.title_en),
            h('p', { class: 'text-[13px]' }, [ref.title_ne, ref.publisher, ref.published_date].filter(Boolean).join(' · ')),
            ref.url ? h('a', { href: ref.url, target: '_blank', rel: 'noopener', class: 'text-sm font-semibold text-primary hover:text-primary-dark' }, 'Open reference →') : null,
            ref.document_url ? h('a', { href: ref.document_url, target: '_blank', rel: 'noopener', class: 'ml-3 text-sm font-semibold text-primary hover:text-primary-dark' }, 'Download document →') : null,
        ])));
    },
});

export default { components: { SyllabusOutline, ReferenceList } };
</script>
