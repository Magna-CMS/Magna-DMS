import { defineStore } from 'pinia'
import { ref } from 'vue'

type ToastTone = 'success' | 'error' | 'info'

interface Toast {
    id: number
    tone: ToastTone
    message: string
}

const THEME_KEY = 'magna-dms.theme'

/** Chrome the whole app shares: theme and toasts. */
export const useUiStore = defineStore('ui', () => {
    const dark = ref(true)
    const toasts = ref<Toast[]>([])

    let nextId = 1

    function initTheme(): void {
        const saved = localStorage.getItem(THEME_KEY)

        dark.value = saved === null
            // Dark is the designed-for look, but a light-mode machine gets light.
            ? window.matchMedia('(prefers-color-scheme: light)').matches === false
            : saved === 'dark'

        applyTheme()
    }

    function toggleTheme(): void {
        dark.value = ! dark.value
        localStorage.setItem(THEME_KEY, dark.value ? 'dark' : 'light')
        applyTheme()
    }

    function applyTheme(): void {
        // `data-theme` on <body>, as the client's stylesheet expects: every
        // token in it is redefined under [data-theme="light"].
        document.body.setAttribute('data-theme', dark.value ? 'dark' : 'light')
    }

    function toast(message: string, tone: ToastTone = 'info'): void {
        const id = nextId++

        toasts.value.push({ id, tone, message })

        window.setTimeout(() => dismiss(id), 4000)
    }

    function dismiss(id: number): void {
        toasts.value = toasts.value.filter((toast) => toast.id !== id)
    }

    return { dark, toasts, initTheme, toggleTheme, toast, dismiss }
})
