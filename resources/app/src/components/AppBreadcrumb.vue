<script setup lang="ts">
import { ChevronRight } from 'lucide-vue-next'
import type { RouteLocationRaw } from 'vue-router'

export interface Crumb {
    label: string
    to?: RouteLocationRaw
}

defineProps<{ crumbs: Crumb[] }>()
</script>

<template>
    <nav class="mb-4 flex flex-wrap items-center gap-1 text-[13px]" aria-label="Breadcrumb">
        <template v-for="(crumb, index) in crumbs" :key="index">
            <ChevronRight
                v-if="index > 0"
                :size="13"
                class="text-slate-400"
                aria-hidden="true"
            />

            <RouterLink
                v-if="crumb.to"
                :to="crumb.to"
                class="rounded-lg px-2 py-1 text-slate-500 transition hover:bg-black/5 hover:text-slate-900 dark:hover:bg-white/10 dark:hover:text-white"
            >
                {{ crumb.label }}
            </RouterLink>

            <span v-else class="px-2 py-1 font-bold" aria-current="page">{{ crumb.label }}</span>
        </template>
    </nav>
</template>
