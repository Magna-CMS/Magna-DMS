<script setup lang="ts">
import { onMounted, ref } from 'vue'

import AppBreadcrumb from '@/components/AppBreadcrumb.vue'
import { errorMessage, http } from '@/lib/http'
import { formatBytes } from '@/lib/format'
import { useConfirmStore } from '@/stores/confirm'
import { useUiStore } from '@/stores/ui'
import type { DmsDocument, Paged } from '@/types/api'

/** Deleted documents. Owners and admins restore them, or purge them to free quota. */
const ui = useUiStore()
const confirm = useConfirmStore()

const rows = ref<DmsDocument[]>([])
const loading = ref(true)

async function load(): Promise<void> {
    try {
        const { data } = await http.get<Paged<DmsDocument>>('/dms/recycle-bin')
        rows.value = data.data
    } catch (caught) {
        ui.toast(errorMessage(caught), 'error')
    } finally {
        loading.value = false
    }
}

async function restore(row: DmsDocument): Promise<void> {
    try {
        await http.post(`/dms/recycle-bin/${row.id}/restore`)
        ui.toast('Document restored.', 'success')
        await load()
    } catch (caught) {
        ui.toast(errorMessage(caught), 'error')
    }
}

async function purge(row: DmsDocument): Promise<void> {
    const ok = await confirm.ask({
        title: 'Delete permanently?',
        body: `"${row.title}" and every version of it will be removed for good.`,
        confirmLabel: 'Delete permanently',
        danger: true,
    })

    if (! ok) {
        return
    }

    try {
        await http.delete(`/dms/recycle-bin/${row.id}`)
        ui.toast('Document deleted.', 'success')
        await load()
    } catch (caught) {
        ui.toast(errorMessage(caught), 'error')
    }
}

onMounted(load)
</script>

<template>
    <div>
        <AppBreadcrumb :crumbs="[{ label: 'Files', to: { name: 'files' } }, { label: 'Recycle bin' }]" />

        <section class="glass-panel p-6">
            <h1 class="mb-5 text-[18px] font-extrabold">Recycle bin</h1>

            <p v-if="loading" class="text-[13px] text-slate-500">Loading…</p>
            <p v-else-if="rows.length === 0" class="py-8 text-center text-[13px] text-slate-500">Nothing has been deleted.</p>

            <ul v-else class="flex flex-col gap-2">
                <li
                    v-for="row in rows"
                    :key="row.id"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-black/5 p-3 dark:border-white/10"
                >
                    <span class="min-w-0">
                        <span class="block truncate text-[13.5px] font-semibold">{{ row.title }}</span>
                        <span class="block truncate text-[12px] text-slate-500">
                            {{ row.current_version?.file_name }}
                            <template v-if="row.current_version"> · {{ formatBytes(row.current_version.file_size) }}</template>
                        </span>
                    </span>
                    <span class="flex gap-2">
                        <button class="btn btn-ghost" type="button" @click="restore(row)">Restore</button>
                        <button class="btn btn-ghost text-danger" type="button" @click="purge(row)">Delete permanently</button>
                    </span>
                </li>
            </ul>
        </section>
    </div>
</template>
