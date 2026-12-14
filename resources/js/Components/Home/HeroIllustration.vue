<template>
    <!-- Original flat illustration: Nepali teacher + students preparing together -->
    <svg viewBox="0 0 560 440" role="img" aria-label="Illustration of Nepali students and a teacher preparing for competitive examinations" class="h-auto w-full">
        <defs>
            <linearGradient id="pm-board" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#12315C" /><stop offset="1" stop-color="#1557A6" />
            </linearGradient>
            <pattern id="pm-dhaka" width="18" height="18" patternUnits="userSpaceOnUse">
                <rect width="18" height="18" fill="#B45309" />
                <path d="M9 2 16 9 9 16 2 9Z" fill="#F59E0B" />
                <circle cx="9" cy="9" r="2" fill="#7C2D12" />
            </pattern>
        </defs>

        <!-- backdrop shapes -->
        <circle cx="470" cy="70" r="90" fill="#F59E0B" opacity="0.16" />
        <circle cx="60" cy="360" r="80" fill="#1557A6" opacity="0.35" />
        <path d="M0 402 Q140 372 280 398 T560 392 V440 H0Z" fill="#0B2545" opacity="0.55" />

        <!-- board -->
        <rect x="150" y="34" width="300" height="196" rx="16" fill="url(#pm-board)" stroke="#DCE9F7" stroke-width="3" />
        <rect x="150" y="34" width="300" height="14" rx="7" fill="url(#pm-dhaka)" />
        <text x="300" y="92" text-anchor="middle" font-family="Mukta, sans-serif" font-size="25" font-weight="700" fill="#FFFFFF">लोकसेवा तयारी</text>
        <rect x="196" y="112" width="150" height="9" rx="4.5" fill="#DCE9F7" opacity="0.85" />
        <rect x="196" y="134" width="208" height="9" rx="4.5" fill="#DCE9F7" opacity="0.55" />
        <rect x="196" y="156" width="116" height="9" rx="4.5" fill="#F59E0B" opacity="0.9" />
        <circle cx="404" cy="186" r="24" fill="none" stroke="#F59E0B" stroke-width="5" />
        <path d="M393 186l8 8 15-16" fill="none" stroke="#FFFFFF" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" />
        <path d="M196 196h92" stroke="#FFFFFF" stroke-width="4" stroke-linecap="round" opacity="0.7" />

        <!-- teacher (left, pointing at board) -->
        <g>
            <circle cx="104" cy="150" r="24" fill="#C68642" />
            <path d="M82 138a24 24 0 0 1 44 0l-4-16a26 26 0 0 0-36 0Z" fill="#1F2937" />
            <!-- dhaka topi -->
            <path d="M84 132l6-20h28l6 20c-13-5-27-5-40 0Z" fill="url(#pm-dhaka)" />
            <path d="M78 268v-66c0-16 12-26 26-26s26 10 26 26v66Z" fill="#F59E0B" />
            <path d="M104 176v92" stroke="#B45309" stroke-width="3" />
            <path d="M126 196l44-34" stroke="#C68642" stroke-width="13" stroke-linecap="round" />
            <path d="M82 204l-22 34" stroke="#C68642" stroke-width="13" stroke-linecap="round" />
            <path d="M84 268h16v74H84Zm24 0h16v74h-16Z" fill="#0B2545" />
            <ellipse cx="90" cy="348" rx="13" ry="6" fill="#111827" />
            <ellipse cx="118" cy="348" rx="13" ry="6" fill="#111827" />
        </g>

        <!-- student with laptop (right) -->
        <g>
            <circle cx="472" cy="196" r="22" fill="#8D5524" />
            <path d="M450 190a22 22 0 0 1 44 0c-6-9-12-13-22-13s-16 4-22 13Z" fill="#111827" />
            <path d="M448 300v-58c0-15 11-24 24-24s24 9 24 24v58Z" fill="#1557A6" />
            <rect x="438" y="272" width="68" height="44" rx="6" fill="#E2E8F0" />
            <rect x="445" y="279" width="54" height="30" rx="4" fill="#0B2545" />
            <path d="M453 294l8 8 14-15" fill="none" stroke="#F59E0B" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" />
            <path d="M452 300h14v48h-14Zm26 0h14v48h-14Z" fill="#334155" />
        </g>

        <!-- student with book (front centre) -->
        <g>
            <circle cx="292" cy="272" r="23" fill="#E0AC69" />
            <path d="M269 266a23 23 0 0 1 46 0l-3-14a25 25 0 0 0-40 0Z" fill="#7C2D12" />
            <path d="M264 368v-52c0-15 12-25 28-25s28 10 28 25v52Z" fill="#0E7C66" />
            <path d="M292 344c-12-8-26-11-40-10v-40c14-1 28 2 40 10 12-8 26-11 40-10v40c-14-1-28 2-40 10Z" fill="#FFFFFF" stroke="#CBD5E1" stroke-width="2" />
            <path d="M292 344v-40" stroke="#1557A6" stroke-width="2.5" />
            <path d="M262 312h20M262 322h20M302 312h20M302 322h20" stroke="#94A3B8" stroke-width="3" stroke-linecap="round" />
        </g>

        <!-- floating study elements -->
        <g font-family="Inter, sans-serif" font-weight="700">
            <rect x="36" y="56" width="86" height="40" rx="12" fill="#FFFFFF" opacity="0.96" />
            <circle cx="56" cy="76" r="9" fill="#DC2626" />
            <text x="71" y="81" font-size="13" fill="#0B2545">LIVE</text>
            <rect x="430" y="96" width="104" height="40" rx="12" fill="#FFFFFF" opacity="0.96" />
            <text x="446" y="121" font-size="13" fill="#0B2545">Mock Test ✓</text>
            <rect x="52" y="300" width="112" height="40" rx="12" fill="#FFFFFF" opacity="0.96" />
            <text x="66" y="325" font-size="13" fill="#0B2545">Current Affairs</text>
        </g>
        <path d="M382 262l7 14 15 2-11 10 3 15-14-7-14 7 3-15-11-10 15-2Z" fill="#F59E0B" />
        <circle cx="180" cy="282" r="7" fill="#F59E0B" />
        <circle cx="512" cy="330" r="6" fill="#DCE9F7" />
    </svg>
</template>
