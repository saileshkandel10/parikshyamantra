<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import Seo from '@/Components/Seo.vue';
import AppCard from '@/Components/AppCard.vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppEmptyState from '@/Components/AppEmptyState.vue';
import AppPagination from '@/Components/AppPagination.vue';
const props = defineProps({ materials: Object, filters: Object, categories: Array, examinations: Array, seo: Object });
const search = ref(props.filters?.search || ''); const category = ref(props.filters?.category || '');
const access = ref(props.filters?.access_level || ''); const mtype = ref(props.filters?.material_type || '');
function apply() { router.get('/resources', { search: search.value || undefined, category: category.value || undefined,
    access_level: access.value || undefined, material_type: mtype.value || undefined }, { preserveState: true, replace: true }); }
</script>
<template>
    <Seo :seo="seo" />
    <PublicLayout>
        <section class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
            <h1>Study Resources</h1><p class="mt-2">अध्ययन स्रोतहरू — notes, past papers and guides.</p>
            <form class="mt-6 flex flex-wrap gap-3" @submit.prevent="apply">
                <input v-model="search" type="search" placeholder="Search resources…" aria-label="Search resources"
                    class="min-h-[44px] flex-1 rounded-xl border border-line px-4 text-[15px] sm:max-w-xs" />
                <select v-model="category" aria-label="Category" class="min-h-[44px] rounded-xl border border-line px-3 text-[15px]" @change="apply">
                    <option value="">All categories</option>
                    <option v-for="c in categories" :key="c.id" :value="c.slug">{{ c.name_en }}</option>
                </select>
                <select v-model="access" aria-label="Access" class="min-h-[44px] rounded-xl border border-line px-3 text-[15px]" @change="apply">
                    <option value="">All access</option><option value="free">Free</option>
                    <option value="registered">Registered</option><option value="enrolled">Enrolled</option><option value="paid">Paid</option>
                </select>
                <select v-model="mtype" aria-label="Type" class="min-h-[44px] rounded-xl border border-line px-3 text-[15px]" @change="apply">
                    <option value="">All types</option><option value="pdf">PDF</option><option value="note">Note</option>
                    <option value="slides">Slides</option><option value="other">Other</option>
                </select>
                <button type="submit" class="min-h-[44px] rounded-xl bg-primary px-5 font-semibold text-white">Search</button>
            </form>
            <AppEmptyState v-if="!materials.data.length" class="mt-8" title="No resources yet" description="Published study materials will appear here." />
            <div v-else class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <AppCard v-for="m in materials.data" :key="m.id">
                    <div class="flex flex-wrap gap-2">
                        <AppBadge class="uppercase">{{ m.material_type }}</AppBadge>
                        <AppBadge variant="neutral" class="capitalize">{{ m.access_level }}</AppBadge>
                        <AppBadge v-if="m.resource_category">{{ m.resource_category.name_en }}</AppBadge>
                    </div>
                    <h3 class="mt-2"><Link :href="`/resources/${m.slug}`" class="hover:text-primary">{{ m.title_en }}</Link></h3>
                    <p v-if="m.title_ne" class="text-sm">{{ m.title_ne }}</p>
                    <p v-if="m.description_en" class="mt-2 line-clamp-3 text-sm">{{ m.description_en }}</p>
                    <p class="mt-3 text-[13px]">{{ m.download_count }} downloads<span v-if="m.price"> · NPR {{ m.price }}</span></p>
                </AppCard>
            </div>
            <AppPagination :links="materials.links" class="mt-6" />
        </section>
    </PublicLayout>
</template>
