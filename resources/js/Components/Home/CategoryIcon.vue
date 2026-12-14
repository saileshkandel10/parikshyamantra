<script setup>
defineProps({ name: { type: String, default: 'grid' } });
const paths = {
    landmark: 'M3 21h18M5 21v-8m4.5 8v-8m5 8v-8M19 21v-8M2.5 13 12 4l9.5 9z',
    school: 'M12 4 2.5 9 12 14l9.5-5zM6 11.5V16c0 1.7 2.7 3 6 3s6-1.3 6-3v-4.5M21.5 9v6',
    shield: 'M12 3l7 2.5V11c0 4.8-3 8.2-7 10-4-1.8-7-5.2-7-10V5.5zM9 11.5l2 2 4-4',
    medal: 'M12 14a5 5 0 1 0 0-10 5 5 0 0 0 0 10ZM8.8 13.5 7 21l5-2.6L17 21l-1.8-7.5',
    flag: 'M5 21V4m0 1h11l-2.5 3.5L16 12H5',
    bank: 'M3 9.5 12 4l9 5.5M4.5 9.5v9m5-9v9m5-9v9m5-9v9M3 21h18M3 18.5h18',
    coins: 'M9 15a6 6 0 1 0 0-12 6 6 0 0 0 0 12Zm6.5-9.8A6 6 0 0 1 21 11a6 6 0 0 1-6 6 6 6 0 0 1-2.5-.5M9 6v6m-2-4.5h4M7 10.5h4',
    compass: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm3.5-12.5-2 5-5 2 2-5z',
    heart: 'M12 20.5S4 15.5 4 9.8A4.6 4.6 0 0 1 12 7a4.6 4.6 0 0 1 8 2.8c0 5.7-8 10.7-8 10.7ZM4 12h4l1.5-2.5L12 14l1.5-2H20',
    leaf: 'M5 19C5 11 10 5 20 4c-.6 10-5.5 15-13 15M5 19c2-5 5.5-8.5 10-10.5',
    stethoscope: 'M6 4v5a4 4 0 0 0 8 0V4M6 4H4.5M14 4h1.5M10 13v3a5 5 0 0 0 10 0v-1.5M20 11a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z',
    drafting: 'M4 20 14.5 4.5a2.1 2.1 0 0 1 3 3L7 20H4Zm13.5-15.5 2 2M4 20l1-4 3 3z',
    briefcase: 'M4 8h16v11H4zM9 8V5.5A1.5 1.5 0 0 1 10.5 4h3A1.5 1.5 0 0 1 15 5.5V8M4 13h16',
    grid: 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
    book: 'M5 4h13a1 1 0 0 1 1 1v15H6a1 1 0 0 1-1-1zM5 19a1 1 0 0 1 1-1h13',
    play: 'M6 4.5v15l13-7.5z',
    chart: 'M4 20V10m6 10V4m6 16v-8m4 8H2',
    users: 'M16 19a4 4 0 0 0-8 0M12 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm7 8a4 4 0 0 0-3-3.8M17.5 4.3a3.5 3.5 0 0 1 0 6.4',
    wallet: 'M3 7a2 2 0 0 1 2-2h13v3M3 7v10a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-8a1 1 0 0 0-1-1H5a2 2 0 0 1-2-2Zm13 7h.01',
    target: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0-4a5 5 0 1 0 0-10 5 5 0 0 0 0 10Zm0-4a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z',
    refresh: 'M20 12a8 8 0 1 1-2.3-5.6M20 3v5h-5',
    globe: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM3 12h18M12 3c2.5 2.6 3.8 5.7 3.8 9S14.5 18.4 12 21c-2.5-2.6-3.8-5.7-3.8-9S9.5 5.6 12 3Z',
    file: 'M7 3h7l5 5v13H7zM14 3v5h5M10 13h5m-5 4h5',
    clock: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0-13v5l3.5 2',
    award: 'M12 15a6 6 0 1 0 0-12 6 6 0 0 0 0 12Zm-3.5 1L7 21l5-2.5L17 21l-1.5-5',
    spark: 'M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8zM19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z',
};
</script>
<template>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path :d="paths[name] || paths.grid" />
    </svg>
</template>
