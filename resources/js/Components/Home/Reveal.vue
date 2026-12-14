<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
// delay (ms) staggers this block after its neighbours; add class
// "reveal-stagger" to stagger the cards inside a grid instead.
defineProps({ delay: { type: Number, default: 0 } });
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
    // Safety: never leave content hidden if IO misbehaves.
    setTimeout(() => el.value?.classList.add('is-visible'), 3000);
});
onBeforeUnmount(() => observer?.disconnect());
</script>
<template>
    <div ref="el" class="reveal" :style="delay ? { '--reveal-delay': delay + 'ms' } : undefined"><slot /></div>
</template>
