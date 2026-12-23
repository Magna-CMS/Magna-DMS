import { defineStore } from 'pinia'
import { ref } from 'vue'

/**
 * The app's own "are you sure".
 *
 * `window.confirm` was doing this job and looked like a different program —
 * worse in the installed app, where a system dialog over a frameless window is
 * jarring, and worse still because a browser's confirm cannot say *why* the
 * thing is irreversible.
 *
 * A store rather than a component per call site: asking is a one-liner that
 * returns a promise, so the calling code reads exactly as it did before.
 *
 *     if (! await confirm.ask({ title: 'Delete this?' })) {
 *         return
 *     }
 */
export interface ConfirmRequest {
    title: string
    /** The consequence, in a sentence. Shown under the title. */
    body?: string
    confirmLabel?: string
    cancelLabel?: string
    /** Red confirm button, for anything that destroys something. */
    danger?: boolean
}

export const useConfirmStore = defineStore('confirm', () => {
    const open = ref(false)
    const request = ref<ConfirmRequest | null>(null)

    let settle: ((answer: boolean) => void) | null = null

    function ask(next: ConfirmRequest): Promise<boolean> {
        // A second question while one is open answers the first with "no"
        // rather than leaving its promise hanging forever.
        settle?.(false)

        request.value = next
        open.value = true

        return new Promise<boolean>((resolve) => {
            settle = resolve
        })
    }

    function answer(value: boolean): void {
        open.value = false

        settle?.(value)
        settle = null
    }

    return { open, request, ask, answer }
})
