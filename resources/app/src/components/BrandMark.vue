<script setup lang="ts">
/** The Magna DMS mark: the folder-and-document glyph beside the name. */
withDefaults(defineProps<{ height?: number }>(), { height: 26 })
</script>

<template>
    <span class="inline-flex items-center gap-2 whitespace-nowrap" role="img" aria-label="Magna DMS">
        <svg :height="height" :width="height" viewBox="0 0 64 64" fill="none" aria-hidden="true">
            <defs>
                <linearGradient id="dms-mark" x1="0" y1="0" x2="64" y2="64" gradientUnits="userSpaceOnUse">
                    <stop stop-color="#6366f1" />
                    <stop offset="1" stop-color="#8b5cf6" />
                </linearGradient>
            </defs>
            <rect width="64" height="64" rx="14" fill="url(#dms-mark)" />
            <path d="M12 22a4 4 0 0 1 4-4h9.5l4 4.5H48a4 4 0 0 1 4 4V44a4 4 0 0 1-4 4H16a4 4 0 0 1-4-4V22Z" fill="#fff" fill-opacity=".92" />
            <rect x="20" y="13" width="18" height="22" rx="2.5" fill="#fff" />
            <path d="M24 19h10M24 24h10M24 29h6" stroke="#6366f1" stroke-width="2" stroke-linecap="round" />
            <path d="M12 30a4 4 0 0 1 4-4h32a4 4 0 0 1 4 4v14a4 4 0 0 1-4 4H16a4 4 0 0 1-4-4V30Z" fill="#fff" fill-opacity=".97" />
            <circle cx="44" cy="37" r="4" fill="#8b5cf6" />
        </svg>
        <span class="text-[16px] font-extrabold tracking-tight" style="color: var(--text-main)">Magna <span style="color: var(--brand)">DMS</span></span>
    </span>
</template>
