<script setup>
import { inject, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import Seo from '@/Components/Seo.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
const props = defineProps({ type: String, articles: Object, filters: Object, categories: Array, examinations: Array, seo: Object });
const base = props.type === 'current_affairs' ? '/current-affairs' : '/blog';
const search = ref(props.filters?.search || '');
const category = ref(props.filters?.category || '');
const month = ref(props.filters?.month || '');
function apply() {
    router.get(base, { search: search.value || undefined, category: category.value || undefined,
        month: props.type === 'current_affairs' ? (month.value || undefined) : undefined },
        { preserveState: true, replace: true });
}
</script>
<template>
    <Seo :seo="seo" />
    <PublicLayout>
        <section class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
            <h1>{{ type === 'current_affairs' ? 'Current Affairs' : 'Blog' }}</h1>
            <p class="mt-2">{{ type === 'current_affairs' ? 'समसामयिक — daily updates for competitive examinations.' : 'Exam preparation articles and study guidance.' }}</p>
            <form class="mt-6 flex flex-wrap gap-3" @submit.prevent="apply">
                <input v-model="search" type="search" placeholder="Search…" aria-label="Search articles"
                    class="min-h-[44px] flex-1 rounded-xl border border-line px-4 text-[15px] sm:max-w-xs" />
                <select v-model="category" aria-label="Category" class="min-h-[44px] rounded-xl border border-line px-3 text-[15px]" @change="apply">
                    <option value="">All categories</option>
                    <option v-for="c in categories" :key="c.id" :value="c.slug">{{ c.name_en }}</option>
                </select>
                <input v-if="type === 'current_affairs'" v-model="month" type="month" aria-label="Month"
                    class="min-h-[44px] rounded-xl border border-line px-3 text-[15px]" @change="apply" />
                <button type="submit" class="min-h-[44px] rounded-xl bg-primary px-5 font-semibold text-white">Search</button>
            </form>
            <AppEmptyState v-if="!articles.data.length" class="mt-8" title="No articles yet"
                description="Published articles will appear here." />
            <div v-else class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <AppCard v-for="a in articles.data" :key="a.id" class="!p-0 overflow-hidden">
                    <img v-if="a.cover_url" :src="a.cover_url" :alt="a.cover_alt || ''" class="h-40 w-full object-cover" />
                    <div class="p-5">
                        <div class="flex flex-wrap gap-2">
                            <AppBadge v-if="a.category">{{ a.category.name_en }}</AppBadge>
                            <AppBadge v-if="a.is_featured" variant="accent">Featured</AppBadge>
                            <AppBadge v-if="a.affairs_date" variant="neutral">{{ a.affairs_date }}</AppBadge>
                        </div>
                        <h3 class="mt-2"><Link :href="`${base}/${a.slug}`" class="hover:text-primary">{{ a.title_en }}</Link></h3>
                        <p v-if="a.title_ne" class="text-sm">{{ a.title_ne }}</p>
                        <p v-if="a.excerpt_en" class="mt-2 line-clamp-3 text-sm">{{ a.excerpt_en }}</p>
                        <p class="mt-3 text-[13px]">{{ a.author?.name }}<span v-if="a.tags?.length"> · {{ a.tags.join(', ') }}</span></p>
                    </div>
                </AppCard>
            </div>
            <AppPagination :links="articles.links" class="mt-6" />
        </section>
    </PublicLayout>
</template>
