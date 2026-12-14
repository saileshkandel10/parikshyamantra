<script setup>
import { computed } from 'vue';

/**
 * ParikshyaMantra icon system — one consistent professional set.
 * 24px grid, 1.8 stroke, round caps/joins, currentColor.
 * Usage: <AppIcon name="book-open" class="h-5 w-5" />
 */
const props = defineProps({
    name: { type: String, default: 'circle' },
    strokeWidth: { type: [Number, String], default: 1.8 },
});

const ICONS = {
    dashboard: '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
    home: '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M9.5 21v-6h5v6"/>',
    users: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.2 3.4-5 6.5-5s5.7 1.8 6.5 5"/><path d="M16 5.2a3.5 3.5 0 0 1 0 5.9M17.8 15.3c2 .7 3.3 2.2 3.7 4.7"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4.5 21c1-3.8 4-5.5 7.5-5.5s6.5 1.7 7.5 5.5"/>',
    'user-check': '<circle cx="10" cy="8" r="3.5"/><path d="M3.5 20c.8-3.2 3.3-5 6.5-5 1.5 0 2.9.4 4 1.2"/><path d="m15.5 18.5 2 2 4-4.5"/>',
    'user-plus': '<circle cx="10" cy="8" r="3.5"/><path d="M3.5 20c.8-3.2 3.3-5 6.5-5 1.4 0 2.7.3 3.8 1"/><path d="M18.5 15v6M15.5 18h6"/>',
    'graduation-cap': '<path d="M12 4 2.5 8.5 12 13l9.5-4.5z"/><path d="M6.5 10.8V16c0 1.7 2.5 3 5.5 3s5.5-1.3 5.5-3v-5.2"/><path d="M21.5 8.5V15"/>',
    briefcase: '<rect x="3" y="7.5" width="18" height="12.5" rx="2"/><path d="M9 7.5V6a3 3 0 0 1 3-3v0a3 3 0 0 1 3 3v1.5M3 13h18"/>',
    building: '<rect x="5" y="3" width="14" height="18" rx="1"/><path d="M9 7h2M13 7h2M9 11h2M13 11h2M9 15h2M13 15h2M10 21v-3h4v3"/>',
    landmark: '<path d="M3 21h18M4 18h16M6 18v-7M10 18v-7M14 18v-7M18 18v-7"/><path d="m12 3 9 5H3z"/>',
    book: '<path d="M5 3h13a1 1 0 0 1 1 1v17H6a2 2 0 0 1-2-2z"/><path d="M4 19a2 2 0 0 1 2-2h13"/>',
    'book-open': '<path d="M12 6c-1.8-1.6-4.2-2-8-2v14c3.8 0 6.2.4 8 2 1.8-1.6 4.2-2 8-2V4c-3.8 0-6.2.4-8 2z"/><path d="M12 6v14"/>',
    layers: '<path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5"/>',
    'clipboard-list': '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4.5V3h6v1.5M9 11h6M9 15h4"/>',
    'clipboard-check': '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4.5V3h6v1.5"/><path d="m9 14.5 2 2 4-4.5"/>',
    'file-text': '<path d="M6 2.5h8L19 7.5v14H6z"/><path d="M14 2.5v5h5M9 13h6M9 17h6"/>',
    folder: '<path d="M3 7a2 2 0 0 1 2-2h4l2 2.5h8a2 2 0 0 1 2 2V17a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
    video: '<rect x="2.5" y="6" width="13" height="12" rx="2"/><path d="m15.5 10.5 6-3.5v10l-6-3.5"/>',
    'play-circle': '<circle cx="12" cy="12" r="9"/><path d="m10 8.5 6 3.5-6 3.5z"/>',
    radio: '<circle cx="12" cy="12" r="2"/><path d="M7.5 7.5a6.4 6.4 0 0 0 0 9M16.5 7.5a6.4 6.4 0 0 1 0 9M5 5a10 10 0 0 0 0 14M19 5a10 10 0 0 1 0 14"/>',
    calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    'calendar-check': '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/><path d="m9 15.5 2 2 4-4"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>',
    target: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.2"/>',
    trophy: '<path d="M7 4h10v5a5 5 0 0 1-10 0z"/><path d="M7 5H4a1 1 0 0 0-1 1c0 2.8 1.8 4.5 4.5 4.8M17 5h3a1 1 0 0 1 1 1c0 2.8-1.8 4.5-4.5 4.8M12 14v3M8.5 21h7M10 17h4l.7 4H9.3z"/>',
    'chart-bar': '<path d="M4 20V10M10 20V4M16 20v-7M21 20H3"/>',
    'chart-line': '<path d="M3 4v16h18"/><path d="m6 15 4.5-5 3.5 3L19 7"/>',
    'trending-up': '<path d="m3 17 6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
    pie: '<path d="M12 3v9h9"/><path d="M20.5 14A9 9 0 1 1 10 3.2"/>',
    wallet: '<path d="M3 7a2 2 0 0 1 2-2h13v3"/><path d="M3 7v11a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-8a1 1 0 0 0-1-1H5a2 2 0 0 1-2-2z"/><circle cx="16.5" cy="15" r="1.1"/>',
    'credit-card': '<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19M6 15h4"/>',
    receipt: '<path d="M5 2.5h14V21l-2.3-1.6L14.4 21l-2.4-1.6L9.6 21l-2.3-1.6L5 21z"/><path d="M8.5 7.5h7M8.5 11.5h7M8.5 15.5h4"/>',
    percent: '<path d="M19 5 5 19"/><circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/>',
    package: '<path d="m12 3 8.5 4.5v9L12 21l-8.5-4.5v-9z"/><path d="m3.5 7.5 8.5 4.5 8.5-4.5M12 12v9"/>',
    'shopping-cart': '<circle cx="9.5" cy="20" r="1.4"/><circle cx="17.5" cy="20" r="1.4"/><path d="M2.5 3.5h2.2l2.5 12h10.6l2-8.5H6"/>',
    settings: '<circle cx="12" cy="12" r="3.2"/><path d="M12 2.8v3M12 18.2v3M2.8 12h3M18.2 12h3M5.5 5.5l2.1 2.1M16.4 16.4l2.1 2.1M18.5 5.5l-2.1 2.1M7.6 16.4l-2.1 2.1"/>',
    shield: '<path d="M12 3 5 5.5v5.7c0 4.6 3 7.7 7 9.3 4-1.6 7-4.7 7-9.3V5.5z"/><path d="m9 11.5 2.2 2.2L15.5 9.5"/>',
    key: '<circle cx="8" cy="15" r="4.5"/><path d="m11.2 11.8 8.3-8.3M17 6l3 3M14.5 8.5l2.5 2.5"/>',
    bell: '<path d="M6 16.5v-5a6 6 0 0 1 12 0v5l1.5 3h-15z"/><path d="M10 21a2.2 2.2 0 0 0 4 0"/>',
    mail: '<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="m3.5 7 8.5 6 8.5-6"/>',
    message: '<path d="M21 12a8 8 0 0 1-8 8H4l-1 1V12a8 8 0 0 1 8-8h2a8 8 0 0 1 8 8z"/><path d="M8.5 11h7M8.5 14.5h4"/>',
    search: '<circle cx="11" cy="11" r="7"/><path d="m20.5 20.5-4.8-4.8"/>',
    compass: '<circle cx="12" cy="12" r="9"/><path d="m15.5 8.5-2 5-5 2 2-5z"/>',
    bookmark: '<path d="M6.5 3.5h11V21L12 16.8 6.5 21z"/>',
    award: '<circle cx="12" cy="9" r="5.5"/><path d="m8.8 13.5-1.8 7 5-2.8 5 2.8-1.8-7"/>',
    'check-circle': '<circle cx="12" cy="12" r="9"/><path d="m8.5 12.5 2.5 2.5 4.5-5.5"/>',
    check: '<path d="m4.5 12.5 5 5L19.5 7"/>',
    alert: '<path d="M12 3.5 22 20H2z"/><path d="M12 10v4.5"/><circle cx="12" cy="17.2" r="0.6"/>',
    pencil: '<path d="M16.5 4.5a2.1 2.1 0 0 1 3 3L8 19l-4 1 1-4z"/><path d="m14.5 6.5 3 3"/>',
    trash: '<path d="M4 6.5h16M9.5 6V3.5h5V6M6.5 6.5l1 14h9l1-14M10 10.5v6M14 10.5v6"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    download: '<path d="M12 3.5v11M7.5 10.5 12 15l4.5-4.5"/><path d="M4 19.5h16"/>',
    upload: '<path d="M12 14.5v-11M7.5 8 12 3.5 16.5 8"/><path d="M4 19.5h16"/>',
    eye: '<path d="M2.5 12S6 5 12 5s9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7z"/><circle cx="12" cy="12" r="3"/>',
    lock: '<rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/><circle cx="12" cy="15.5" r="1.2"/>',
    globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.7 2.6 4 5.6 4 9s-1.3 6.4-4 9c-2.7-2.6-4-5.6-4-9s1.3-6.4 4-9z"/>',
    newspaper: '<path d="M4 5h13v14H6a2 2 0 0 1-2-2z"/><path d="M17 9h2.5A1.5 1.5 0 0 1 21 10.5V17a2 2 0 0 1-2 2"/><path d="M7.5 9h6M7.5 13h6M7.5 16.5h4"/>',
    megaphone: '<path d="m3 11 14-5v12L3 13z"/><path d="M7 13.5V18a2 2 0 0 0 4 0v-3.2M20 9.5a4 4 0 0 1 0 5"/>',
    sparkles: '<path d="M11 4l1.3 3.7L16 9l-3.7 1.3L11 14l-1.3-3.7L6 9l3.7-1.3z"/><path d="M18.5 14.5l.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8z"/>',
    'list-checks': '<path d="m3.5 6 1.8 1.8L8.5 4.5M3.5 12.5l1.8 1.8 3.2-3.3M3.5 19l1.8 1.8 3.2-3.3"/><path d="M12 6h8.5M12 12.5h8.5M12 19h8.5"/>',
    list: '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="0.8"/><circle cx="4.5" cy="12" r="0.8"/><circle cx="4.5" cy="18" r="0.8"/>',
    flask: '<path d="M10 3h4M10.5 3v5.5L5 19a1.6 1.6 0 0 0 1.4 2.5h11.2A1.6 1.6 0 0 0 19 19l-5.5-10.5V3"/><path d="M7.5 15h9"/>',
    scale: '<path d="M12 4v16M7 20h10M12 6H5m7 0h7"/><path d="m5 6-2.5 6a3.6 3.6 0 0 0 5 0zM19 6l-2.5 6a3.6 3.6 0 0 0 5 0z"/>',
    stethoscope: '<path d="M5 3.5v5a4.5 4.5 0 0 0 9 0v-5"/><circle cx="5" cy="3" r="1.2"/><circle cx="14" cy="3" r="1.2"/><path d="M9.5 13v2.5a5 5 0 0 0 10 0V14"/><circle cx="19.5" cy="11" r="2.2"/>',
    leaf: '<path d="M5 19C5 10 11 4.5 20 4c.5 9-5 15-14 15"/><path d="M5 19c2-6 6-10 11-12"/>',
    cpu: '<rect x="6" y="6" width="12" height="12" rx="1.5"/><rect x="10" y="10" width="4" height="4"/><path d="M9 6V3M15 6V3M9 21v-3M15 21v-3M6 9H3M6 15H3M21 9h-3M21 15h-3"/>',
    logout: '<path d="M14 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4"/><path d="M10 8l-4 4 4 4M6 12h10"/>',
    'chevron-down': '<path d="m5.5 9 6.5 6.5L18.5 9"/>',
    'chevron-right': '<path d="m9.5 5.5 6.5 6.5-6.5 6.5"/>',
    'chevron-left': '<path d="m14.5 5.5-6.5 6.5 6.5 6.5"/>',
    'arrow-right': '<path d="M4 12h15M14 6.5 19.5 12 14 17.5"/>',
    'arrow-left': '<path d="M20 12H5M10 6.5 4.5 12 10 17.5"/>',
    'arrow-up': '<path d="M12 20V5M6.5 10 12 4.5 17.5 10"/>',
    'arrow-down': '<path d="M12 4v15M6.5 14 12 19.5 17.5 14"/>',
    menu: '<path d="M4 7h16M4 12h16M4 17h16"/>',
    x: '<path d="M6 6l12 12M18 6 6 18"/>',
    filter: '<path d="M4 5h16l-6.2 7.5V19l-3.6 2v-8.5z"/>',
    refresh: '<path d="M20 12a8 8 0 1 1-2.3-5.7M20 3.5V8h-4.5"/>',
    database: '<ellipse cx="12" cy="5.5" rx="7.5" ry="2.8"/><path d="M4.5 5.5v13c0 1.5 3.4 2.8 7.5 2.8s7.5-1.3 7.5-2.8v-13"/><path d="M4.5 12c0 1.5 3.4 2.8 7.5 2.8s7.5-1.3 7.5-2.8"/>',
    image: '<rect x="3" y="4.5" width="18" height="15" rx="2"/><circle cx="8.5" cy="9.5" r="1.6"/><path d="m4.5 18 5-5 3.5 3.5L17 12.5l2.5 2.5"/>',
    link: '<path d="M10 14a4.2 4.2 0 0 0 6 0l3-3a4.24 4.24 0 1 0-6-6l-1.5 1.5"/><path d="M14 10a4.2 4.2 0 0 0-6 0l-3 3a4.24 4.24 0 1 0 6 6L12.5 17.5"/>',
    phone: '<path d="M5.5 3.5h3l1.5 5-2 1.8a12.5 12.5 0 0 0 5.7 5.7l1.8-2 5 1.5v3a2 2 0 0 1-2.2 2A17.5 17.5 0 0 1 3.5 5.7a2 2 0 0 1 2-2.2z"/>',
    'map-pin': '<path d="M12 21s-7-5.6-7-11a7 7 0 0 1 14 0c0 5.4-7 11-7 11z"/><circle cx="12" cy="10" r="2.8"/>',
    star: '<path d="m12 3.5 2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8L3.5 9.7l5.9-.9z"/>',
    heart: '<path d="M12 20.5S3.5 15.5 3.5 9.6A4.6 4.6 0 0 1 12 6.7a4.6 4.6 0 0 1 8.5 2.9c0 5.9-8.5 10.9-8.5 10.9z"/>',
    zap: '<path d="M13 2.5 4.5 13.5H11L9.8 21.5 18.5 10H12z"/>',
    printer: '<path d="M7 8V3.5h10V8"/><rect x="3.5" y="8" width="17" height="8" rx="2"/><path d="M7 13.5h10v7H7z"/>',
    send: '<path d="m21 3.5-9.5 9.5M21 3.5 14 21l-2.5-8L3.5 10.5z"/>',
    history: '<path d="M3.5 12a8.5 8.5 0 1 1 2.5 6"/><path d="M3.5 21v-5h5M12 8v4.5l3 2"/>',
    flag: '<path d="M5 21.5v-18"/><path d="M5 4c4-2 7 2 12 0v8c-5 2-8-2-12 0"/>',
    'help-circle': '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.3A2.6 2.6 0 1 1 12 12.5V14"/><circle cx="12" cy="17.2" r="0.6"/>',
    circle: '<circle cx="12" cy="12" r="8.5"/>',
    flame: '<path d="M12 21.5a6.5 6.5 0 0 0 6.5-6.5c0-4-3.5-6-5-9.5-1.8 1.5-2.5 3.2-2.5 5C9.8 9 8.8 7.3 8.5 5 6.3 7.3 5.5 10 5.5 12.5A6.5 6.5 0 0 0 12 21.5z"/>',
    timer: '<circle cx="12" cy="13" r="8"/><path d="M12 9.5V13l2.5 2M9.5 2.5h5M12 2.5V5"/>',
    'file-check': '<path d="M6 2.5h8L19 7.5v14H6z"/><path d="M14 2.5v5h5"/><path d="m9 15 2 2 4-4.5"/>',
    'inbox': '<path d="M3.5 13.5 6 4.5h12l2.5 9V19a1.5 1.5 0 0 1-1.5 1.5H5A1.5 1.5 0 0 1 3.5 19z"/><path d="M3.5 13.5H9l1.2 2h3.6l1.2-2h5.5"/>',
    'graduation': '<path d="M12 4 2.5 8.5 12 13l9.5-4.5z"/><path d="M6.5 10.8V16c0 1.7 2.5 3 5.5 3s5.5-1.3 5.5-3v-5.2"/><path d="M21.5 8.5V15"/>',
};

const inner = computed(() => ICONS[props.name] ?? ICONS.circle);
</script>

<template>
    <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        :stroke-width="strokeWidth"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
        focusable="false"
        v-html="inner"
    />
</template>
