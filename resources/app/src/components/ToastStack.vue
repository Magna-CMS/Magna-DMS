<script setup lang="ts">
import { useUiStore } from '@/stores/ui'

const ui = useUiStore()

const tones: Record<string, string> = {
    success: 'text-success',
    error: 'text-danger',
    info: 'text-primary',
}
</script>

<template>
    <!--
        Above the dialogs as well as the shell: a toast raised by something that
        failed inside a modal has to be readable over it, and at the old z-50 it
        sat under both.
    -->
    <div
        class="fixed bottom-24 right-5 z-[560] flex flex-col gap-2 md:bottom-5"
        aria-live="polite"
    >
        <div v-for="toast in ui.toasts" :key="toast.id" class="toast">
            <span :class="tones[toast.tone]">●</span>
            <span>{{ toast.message }}</span>
        </div>
    </div>
</template>
