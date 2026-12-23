<script setup lang="ts">
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'
import { computed } from 'vue'

/**
 * Numbered paging for the long lists.
 *
 * "Load more" was fine while a list was read as a thread, but it makes a long
 * one impossible to navigate: there is no way back to where you were, no sense
 * of how much is left, and the DOM keeps growing until the tab is slow. This
 * replaces it — a window of page numbers, first and last always reachable, and
 * a count so the size of the thing is visible before you start.
 */
const props = defineProps<{
    page: number
    perPage: number
    total: number
    /** Disables the controls while a page is in flight. */
    busy?: boolean
}>()

const emit = defineEmits<{ (event: 'update:page', page: number): void }>()

const pages = computed(() => Math.max(1, Math.ceil(props.total / props.perPage)))

const from = computed(() => (props.total === 0 ? 0 : (props.page - 1) * props.perPage + 1))
const to = computed(() => Math.min(props.page * props.perPage, props.total))

/**
 * First, last, and the pages either side of the current one, with gaps marked.
 * Seven slots at most, so the control never wraps on a phone.
 */
const window = computed<(number | 'gap')[]>(() => {
    const last = pages.value

    if (last <= 7) {
        return Array.from({ length: last }, (_, index) => index + 1)
    }

    const current = props.page
    const middle = [current - 1, current, current + 1].filter((n) => n > 1 && n < last)
    const slots: (number | 'gap')[] = [1]

    if (middle[0] !== undefined && middle[0] > 2) {
        slots.push('gap')
    }

    slots.push(...middle)

    if ((middle.at(-1) ?? 1) < last - 1) {
        slots.push('gap')
    }

    slots.push(last)

    return slots
})

function go(page: number): void {
    if (page < 1 || page > pages.value || page === props.page || props.busy === true) {
        return
    }

    emit('update:page', page)
}
</script>

<template>
    <nav v-if="total > perPage" class="pagination" aria-label="Pagination">
        <p class="pagination-count">
            <span class="font-mono">{{ from }}–{{ to }}</span> of
            <span class="font-mono">{{ total }}</span>
        </p>

        <div class="pagination-controls">
            <button
                class="pagination-step"
                type="button"
                :disabled="page <= 1 || busy"
                aria-label="Previous page"
                @click="go(page - 1)"
            >
                <ChevronLeft :size="15" aria-hidden="true" />
            </button>

            <template v-for="(slot, index) in window" :key="`${slot}-${index}`">
                <span v-if="slot === 'gap'" class="pagination-gap" aria-hidden="true">…</span>
                <button
                    v-else
                    class="pagination-page"
                    :class="{ active: slot === page }"
                    type="button"
                    :disabled="busy"
                    :aria-label="`Page ${slot}`"
                    :aria-current="slot === page ? 'page' : undefined"
                    @click="go(slot)"
                >
                    {{ slot }}
                </button>
            </template>

            <button
                class="pagination-step"
                type="button"
                :disabled="page >= pages || busy"
                aria-label="Next page"
                @click="go(page + 1)"
            >
                <ChevronRight :size="15" aria-hidden="true" />
            </button>
        </div>
    </nav>
</template>
