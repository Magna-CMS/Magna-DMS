<script setup lang="ts">
import { MoreVertical } from 'lucide-vue-next'
import { onBeforeUnmount, onMounted, ref } from 'vue'

/**
 * The three dots on a row: rename, delete, whatever the row offers.
 *
 * A shared component because the same control now hangs off departments,
 * projects and folders, and three hand-rolled dropdowns would behave three
 * slightly different ways. Closes on an outside click and on Escape, which is
 * the part everybody forgets to write twice.
 *
 * These rows are links, so every click inside this menu is both stopped and
 * default-prevented at the root. Stopping propagation alone was not enough and
 * was the whole bug: it kept the click from reaching RouterLink's own handler,
 * but an anchor's navigation is the click's *default action*, decided from the
 * target's nearest ancestor anchor and run after dispatch. With vue-router's
 * handler skipped and nothing calling preventDefault, the browser did a full
 * page load to the row's href — so Rename and Delete opened the next screen, and
 * a delete that had already fired landed on a page for a folder that no longer
 * existed ("No query results for model [Folder]").
 */
const open = ref(false)
const root = ref<HTMLElement | null>(null)

function toggle(event: Event): void {
    event.preventDefault()
    event.stopPropagation()

    open.value = ! open.value
}

function close(): void {
    open.value = false
}

function onDocumentClick(event: MouseEvent): void {
    if (root.value !== null && ! root.value.contains(event.target as Node)) {
        close()
    }
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        close()
    }
}

onMounted(() => {
    document.addEventListener('click', onDocumentClick)
    document.addEventListener('keydown', onKeydown)
})

onBeforeUnmount(() => {
    document.removeEventListener('click', onDocumentClick)
    document.removeEventListener('keydown', onKeydown)
})

defineExpose({ close })
</script>

<template>
    <span ref="root" class="row-menu" @click.stop.prevent>
        <button
            class="row-menu-trigger"
            type="button"
            :aria-expanded="open"
            aria-haspopup="menu"
            aria-label="More actions"
            @click="toggle"
        >
            <MoreVertical :size="16" aria-hidden="true" />
        </button>

        <span v-if="open" class="row-menu-panel" role="menu" @click="close">
            <slot />
        </span>
    </span>
</template>
