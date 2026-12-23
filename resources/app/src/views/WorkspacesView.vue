<script setup lang="ts">
import { Building2, Plus } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import AppBreadcrumb from '@/components/AppBreadcrumb.vue'
import BaseModal from '@/components/BaseModal.vue'
import { errorMessage, http } from '@/lib/http'
import { formatBytes } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import type { Usage, Wrapped } from '@/types/api'

/** Your workspaces, the one you are in, and how much of its allowance is used. */
const auth = useAuthStore()
const ui = useUiStore()
const router = useRouter()

const usage = ref<Usage | null>(null)
const creating = ref(false)
const name = ref('')

const filesShare = computed(() => share(usage.value?.files.used ?? 0, usage.value?.files.limit ?? null))
const storageShare = computed(() => share(usage.value?.storage_bytes.used ?? 0, usage.value?.storage_bytes.limit ?? null))

function share(used: number, limit: number | null): number {
    return limit === null || limit === 0 ? 0 : Math.min(100, Math.round((used / limit) * 100))
}

async function loadUsage(): Promise<void> {
    if (auth.workspaceId === null) {
        return
    }

    try {
        const { data } = await http.get<Wrapped<Usage>>('/dms/usage')
        usage.value = data.data
    } catch {
        usage.value = null
    }
}

async function create(): Promise<void> {
    try {
        const { data } = await http.post<Wrapped<{ id: string }>>('/dms/workspaces', { name: name.value })
        await auth.refresh()
        auth.switchWorkspace(data.data.id)
        creating.value = false
        name.value = ''
        ui.toast('Workspace created.', 'success')
        await router.push({ name: 'files' })
        window.location.reload()
    } catch (caught) {
        ui.toast(errorMessage(caught), 'error')
    }
}

async function open(id: string): Promise<void> {
    auth.switchWorkspace(id)
    await router.push({ name: 'files' })
    window.location.reload()
}

onMounted(loadUsage)
</script>

<template>
    <div>
        <AppBreadcrumb :crumbs="[{ label: 'Workspaces' }]" />

        <section class="glass-panel mb-6 p-6">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-[18px] font-extrabold">Your workspaces</h1>
                <button class="btn btn-primary" type="button" @click="creating = true">
                    <Plus :size="14" aria-hidden="true" /> New workspace
                </button>
            </div>

            <p v-if="auth.workspaces.length === 0" class="py-6 text-center text-[13px] text-slate-500">
                You are not in a workspace yet. Create one to start filing documents.
            </p>

            <div v-else class="folder-grid">
                <button
                    v-for="workspace in auth.workspaces"
                    :key="workspace.id"
                    class="folder-card text-left"
                    type="button"
                    @click="open(workspace.id)"
                >
                    <span class="folder-icon" style="background: linear-gradient(135deg, #6366f1, #8b5cf6)">
                        <Building2 :size="20" aria-hidden="true" />
                    </span>
                    <span>
                        <span class="folder-name block">{{ workspace.name }}</span>
                        <span class="folder-meta">
                            <span class="folder-type-tag capitalize">{{ workspace.role }}</span>
                            <template v-if="workspace.id === auth.workspaceId"> · current</template>
                        </span>
                    </span>
                </button>
            </div>
        </section>

        <section v-if="usage" class="glass-panel p-6">
            <h2 class="mb-4 text-[15px] font-bold">Usage in {{ auth.current?.name }}</h2>

            <div class="grid gap-6 sm:grid-cols-2">
                <div>
                    <p class="mb-2 text-[13px] font-medium">
                        Files — {{ usage.files.used }}
                        <span v-if="usage.files.limit !== null" class="text-slate-500">of {{ usage.files.limit }}</span>
                        <span v-else class="text-slate-500">(no limit)</span>
                    </p>
                    <div v-if="usage.files.limit !== null" class="storage-bar-track">
                        <div class="storage-bar-fill" :style="{ width: filesShare + '%' }" />
                    </div>
                </div>

                <div>
                    <p class="mb-2 text-[13px] font-medium">
                        Storage — {{ formatBytes(usage.storage_bytes.used) }}
                        <span v-if="usage.storage_bytes.limit !== null" class="text-slate-500">of {{ formatBytes(usage.storage_bytes.limit) }}</span>
                        <span v-else class="text-slate-500">(no limit)</span>
                    </p>
                    <div v-if="usage.storage_bytes.limit !== null" class="storage-bar-track">
                        <div class="storage-bar-fill" :style="{ width: storageShare + '%' }" />
                    </div>
                </div>
            </div>
        </section>

        <BaseModal :open="creating" title="New workspace" @close="creating = false">
            <form class="flex flex-col gap-4" @submit.prevent="create">
                <div>
                    <label class="mb-1.5 block text-[13px] font-medium" for="ws-name">Name</label>
                    <input id="ws-name" v-model="name" class="field" required maxlength="200" placeholder="Acme Studio">
                </div>
                <div class="flex justify-end gap-2">
                    <button class="btn btn-ghost" type="button" @click="creating = false">Cancel</button>
                    <button class="btn btn-primary" type="submit">Create</button>
                </div>
            </form>
        </BaseModal>
    </div>
</template>
