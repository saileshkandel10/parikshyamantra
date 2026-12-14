<script setup>
import { onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
const props = defineProps({ url: String, fields: Object, provider: String });
const form = ref(null);
onMounted(() => form.value?.submit());
</script>
<template>
    <Head :title="'Redirecting to ' + provider" />
    <div class="mx-auto max-w-md px-4 py-16 text-center">
        <h1 class="text-xl font-bold text-heading">Redirecting to {{ provider }}…</h1>
        <p class="mt-2 text-sm">Please wait. Do not press back.</p>
        <form ref="form" :action="url" method="post" class="mt-6">
            <input v-for="(v, k) in fields" :key="k" type="hidden" :name="k" :value="v" />
            <button type="submit" class="font-semibold text-primary">Continue to payment</button>
        </form>
    </div>
</template>
