<script setup lang="ts">
import { Building2, Copyright, FileText, FolderTree, Github, LogOut, Moon, Search, Sun, Trash2, Users } from 'lucide-vue-next'
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import BrandMark from '@/components/BrandMark.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import UploadTray from '@/components/UploadTray.vue'
import { http } from '@/lib/http'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import type { DmsDocument, Wrapped } from '@/types/api'

/**
 * Ambient wallpaper, a floating dock, a fixed header. The dock is icon-only
 * with tooltips; every item is still a real link with an accessible name.
 */
const auth = useAuthStore()
const ui = useUiStore()
const route = useRoute()
const router = useRouter()

const dockWrapper = ref<HTMLElement | null>(null)
const dockTip = ref<{ label: string; top: number } | null>(null)

function showTip(event: MouseEvent, label: string): void {
    const wrapper = dockWrapper.value
    const item = event.currentTarget as HTMLElement

    if (wrapper === null) {
        return
    }

    const itemBox = item.getBoundingClientRect()
    const wrapperBox = wrapper.getBoundingClientRect()

    dockTip.value = { label, top: itemBox.top - wrapperBox.top + itemBox.height / 2 }
}

const items = computed(() =>
    [
        { name: 'files', label: 'Files', icon: FolderTree, show: true },
        { name: 'people', label: 'People', icon: Users, show: true },
        { name: 'recycle-bin', label: 'Recycle bin', icon: Trash2, show: auth.isAdmin },
        { name: 'workspaces', label: 'Workspaces', icon: Building2, show: true },
    ].filter((item) => item.show),
)

const TREE_VIEWS = ['files', 'folder', 'document']

function isActive(name: string): boolean {
    return name === 'files' ? TREE_VIEWS.includes(String(route.name)) : route.name === name
}

const initials = computed(() =>
    (auth.user?.name ?? '')
        .split(' ')
        .map((part) => part[0] ?? '')
        .slice(0, 2)
        .join('')
        .toUpperCase(),
)

const year = new Date().getFullYear()

/* Quick open: a title search that lists what the caller may open. */
const term = ref('')
const hits = ref<DmsDocument[]>([])
let timer: number | undefined

watch(term, (value) => {
    window.clearTimeout(timer)

    if (value.trim().length < 2) {
        hits.value = []

        return
    }

    timer = window.setTimeout(async () => {
        try {
            const { data } = await http.get<Wrapped<DmsDocument[]>>('/dms/search', { params: { q: value.trim() } })
            hits.value = data.data
        } catch {
            hits.value = []
        }
    }, 250)
})

async function open(document: DmsDocument): Promise<void> {
    term.value = ''
    hits.value = []
    await router.push({ name: 'document', params: { document: document.id } })
}

async function switchWorkspace(event: Event): Promise<void> {
    auth.switchWorkspace((event.target as HTMLSelectElement).value)
    await router.push({ name: 'files' })
    window.location.reload()
}
</script>

<template>
    <div class="app-shell">
        <div class="desktop-wallpaper" aria-hidden="true">
            <div class="ambient-blob blob-1" />
            <div class="ambient-blob blob-2" />
            <div class="ambient-blob blob-3" />
        </div>

        <header class="top-header glass-panel">
            <RouterLink class="header-left brand-link" :to="{ name: 'files' }" aria-label="Magna DMS, your files">
                <BrandMark :height="28" />
            </RouterLink>

            <div class="header-search relative">
                <Search :size="16" style="color: var(--text-faint)" aria-hidden="true" />
                <label class="sr-only" for="global-search">Search documents by title</label>
                <input
                    id="global-search"
                    v-model="term"
                    type="search"
                    placeholder="Search documents…"
                    autocomplete="off"
                >

                <ul
                    v-if="hits.length > 0"
                    class="glass-panel absolute left-0 right-0 top-full z-50 mt-2 max-h-80 overflow-auto p-2"
                    style="background: var(--glass-bg-solid)"
                >
                    <li v-for="hit in hits" :key="hit.id">
                        <button
                            class="flex w-full items-center gap-3 rounded-xl p-2.5 text-[13px] hover:bg-white/5"
                            type="button"
                            @click="open(hit)"
                        >
                            <FileText :size="16" class="shrink-0 text-primary" aria-hidden="true" />
                            <span class="truncate font-medium">{{ hit.title }}</span>
                        </button>
                    </li>
                </ul>
            </div>

            <div class="header-right">
                <select
                    v-if="auth.workspaces.length > 1"
                    class="field w-auto max-w-44 py-1.5 text-[12.5px]"
                    :value="auth.workspaceId ?? ''"
                    aria-label="Workspace"
                    @change="switchWorkspace"
                >
                    <option v-for="workspace in auth.workspaces" :key="workspace.id" :value="workspace.id">
                        {{ workspace.name }}
                    </option>
                </select>
                <span v-else-if="auth.current" class="hidden text-[12.5px] sm:inline" style="color: var(--text-muted)">
                    {{ auth.current.name }}
                </span>

                <button
                    class="icon-btn"
                    type="button"
                    :aria-label="ui.dark ? 'Switch to light theme' : 'Switch to dark theme'"
                    @click="ui.toggleTheme()"
                >
                    <component :is="ui.dark ? Moon : Sun" :size="18" aria-hidden="true" />
                </button>

                <span class="user-avatar" :title="auth.user?.name ?? ''">{{ initials }}</span>

                <a class="icon-btn" href="/" aria-label="Back to the site" title="Back to the site">
                    <LogOut :size="18" aria-hidden="true" />
                </a>
            </div>
        </header>

        <aside ref="dockWrapper" class="dock-wrapper" aria-label="Sections">
            <span v-if="dockTip !== null" class="dock-tip" :style="{ top: dockTip.top + 'px' }" aria-hidden="true">{{ dockTip.label }}</span>

            <nav class="dock glass-panel" @mouseleave="dockTip = null">
                <div class="dock-rail">
                    <RouterLink
                        v-for="item in items"
                        :key="item.name"
                        class="dock-item"
                        :class="{ active: isActive(item.name) }"
                        :to="{ name: item.name }"
                        :aria-label="item.label"
                        :aria-current="isActive(item.name) ? 'page' : undefined"
                        @mouseenter="showTip($event, item.label)"
                    >
                        <component :is="item.icon" :size="20" aria-hidden="true" />
                    </RouterLink>
                </div>
            </nav>
        </aside>

        <main class="main-wrapper is-wide">
            <section class="min-w-0">
                <slot />
            </section>
        </main>

        <footer class="site-footer">
            <p class="site-footer-left">
                <Copyright :size="13" aria-hidden="true" />
                {{ year }} Magna DMS
            </p>

            <p class="site-footer-right">
                <a
                    class="site-footer-icon"
                    href="https://github.com/Magna-CMS/Magna-DMS"
                    target="_blank"
                    rel="noopener noreferrer"
                    aria-label="Magna DMS on GitHub"
                >
                    <Github :size="15" aria-hidden="true" />
                </a>
            </p>
        </footer>

        <UploadTray />
        <ConfirmDialog />
    </div>
</template>
