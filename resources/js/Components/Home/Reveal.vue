<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
const el = ref(null);
let observer = null;
onMounted(() => {
    if (!el.value || typeof IntersectionObserver === 'undefined') {
        el.value?.classList.add('is-visible');
        return;
    }
    observer = new IntersectionObserver((entries) => {
        entries.forEach((e) => {
            if (e.isIntersecting) {
                e.target.classList.add('is-visible');
                observer?.unobserve(e.target);
            }
        });
    }, { threshold: 0.08 });
    observer.observe(el.value);
});
onBeforeUnmount(() => observer?.disconnect());
</script>
<template>
    <div ref="el" class="reveal"><slot /></div>
</template>
