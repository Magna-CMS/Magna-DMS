<script setup lang="ts">
import { X } from 'lucide-vue-next'
import { onMounted, onUnmounted, ref, watch } from 'vue'

const props = withDefaults(
    defineProps<{
        open: boolean
        title: string
        /**
         * `wide` for forms with enough fields to run past the height of a laptop
         * screen. Those lay their fields out in two columns instead of one long
         * strip that overflows the viewport and slides under the header.
         */
        size?: 'default' | 'wide'
    }>(),
    { size: 'default' },
)
const emit = defineEmits<{ close: [] }>()

const panel = ref<HTMLElement | null>(null)
let previouslyFocused: HTMLElement | null = null

function onKeydown(event: KeyboardEvent): void {
    if (! props.open) {
        return
    }

    if (event.key === 'Escape') {
        emit('close')

        return
    }

    // Keep tabbing inside the dialog; otherwise focus wanders behind the
    // backdrop and the modal becomes a trap for anyone not using a mouse.
    if (event.key !== 'Tab' || panel.value === null) {
        return
    }

    const focusable = panel.value.querySelectorAll<HTMLElement>(
        'a[href], button:not([disabled]), input:not([disabled]), select, textarea, [tabindex]:not([tabindex="-1"])',
    )

    if (focusable.length === 0) {
        return
    }

    const first = focusable[0]
    const last = focusable[focusable.length - 1]

    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault()
        last.focus()
    } else if (! event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first.focus()
    }
}

watch(
    () => props.open,
    async (open) => {
        if (open) {
            previouslyFocused = document.activeElement as HTMLElement | null
            await new Promise((resolve) => setTimeout(resolve, 0))
            panel.value?.querySelector<HTMLElement>('input, select, textarea, button')?.focus()

            return
        }

        // Put focus back where it came from, so the keyboard does not jump to
        // the top of the page every time a dialog closes.
        previouslyFocused?.focus()
    },
)

onMounted(() => document.addEventListener('keydown', onKeydown))
onUnmounted(() => document.removeEventListener('keydown', onKeydown))
</script>

<template>
    <Teleport to="body">
        <!--
            z-520 puts this above the fixed header and the dock, which both sit
            at 100. At Tailwind's z-50 the header drew straight over the top of
            every dialog — which is what made the add-a-person form look like it
            was tucked underneath it.
        -->
        <!--
            The backdrop deliberately does nothing when clicked. It used to
            close the dialog, and a stray click beside a half-filled
            add-a-person form threw the whole thing away. Closing is an
            explicit act: the X, a Cancel button, or Escape.
        -->
        <div
            v-if="open"
            class="fixed inset-0 z-[520] flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-sm"
        >
            <!-- Capped to the viewport and scrolled inside itself: a tall form
                 used to run off the top of the screen, under the fixed header,
                 where its first fields could not be reached at all. -->
            <div
                ref="panel"
                class="glass-panel w-full overflow-y-auto p-6"
                :class="size === 'wide' ? 'max-w-3xl' : 'max-w-lg'"
                style="max-height: calc(100vh - 4rem)"
                role="dialog"
                aria-modal="true"
                :aria-label="title"
            >
                <div class="mb-4 flex items-start justify-between gap-3">
                    <h2 class="text-base font-bold">{{ title }}</h2>
                    <button
                        type="button"
                        class="rounded-lg p-1.5 text-slate-500 transition hover:bg-black/5 dark:hover:bg-white/10"
                        aria-label="Close"
                        @click="emit('close')"
                    >
                        <X :size="17" aria-hidden="true" />
                    </button>
                </div>

                <slot />
            </div>
        </div>
    </Teleport>
</template>
