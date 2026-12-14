<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import Seo from '@/Components/Seo.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
const props = defineProps({ notices: Object, filters: Object, seo: Object });
const search = ref(props.filters?.search || ''); const type = ref(props.filters?.type || '');
function apply() { router.get('/notices', { search: search.value || undefined, type: type.value || undefined }, { preserveState: true, replace: true }); }
const fmt = (d) => d ? new Date(d).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '';
</script>
<template>
    <Seo :seo="seo" />
    <PublicLayout>
        <section class="mx-auto w-full max-w-5xl px-4 py-12 sm:px-6 lg:px-8">
            <h1>Notices</h1><p class="mt-2">सूचनाहरू — official notices, results, vacancies and admit cards.</p>
            <form class="mt-6 flex flex-wrap gap-3" @submit.prevent="apply">
                <input v-model="search" type="search" placeholder="Search notices…" aria-label="Search notices"
                    class="min-h-[44px] flex-1 rounded-xl border border-line px-4 text-[15px] sm:max-w-xs" />
                <select v-model="type" aria-label="Notice type" class="min-h-[44px] rounded-xl border border-line px-3 text-[15px]" @change="apply">
                    <option value="">All types</option>
                    <option value="notice">Notice</option><option value="announcement">Announcement</option>
                    <option value="result">Result</option><option value="vacancy">Vacancy</option><option value="admit_card">Admit card</option>
                </select>
                <button type="submit" class="min-h-[44px] rounded-xl bg-primary px-5 font-semibold text-white">Search</button>
            </form>
            <AppEmptyState v-if="!notices.data.length" class="mt-8" title="No notices" description="Published notices will appear here." />
            <div v-else class="mt-8 space-y-3">
                <AppCard v-for="n in notices.data" :key="n.id">
                    <div class="flex flex-wrap items-center gap-2">
                        <AppBadge class="capitalize">{{ n.type.replace('_', ' ') }}</AppBadge>
                        <AppBadge v-if="n.is_pinned" variant="accent">Pinned</AppBadge>
                        <AppBadge v-if="n.audience !== 'all'" variant="neutral" class="capitalize">For {{ n.audience }}</AppBadge>
                        <span class="text-[13px]">{{ fmt(n.published_at) }}</span>
                    </div>
                    <h3 class="mt-2"><Link :href="`/notices/${n.slug}`" class="hover:text-primary">{{ n.title_en }}</Link></h3>
                    <p v-if="n.title_ne" class="text-sm">{{ n.title_ne }}</p>
                </AppCard>
            </div>
            <AppPagination :links="notices.links" class="mt-6" />
        </section>
    </PublicLayout>
</template>
