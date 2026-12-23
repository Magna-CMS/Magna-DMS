<script setup lang="ts">
import { FileText, FolderPlus, Pencil, Trash2, Upload } from 'lucide-vue-next'
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import AppBreadcrumb from '@/components/AppBreadcrumb.vue'
import AppPagination from '@/components/AppPagination.vue'
import AssignmentPanel from '@/components/AssignmentPanel.vue'
import BaseModal from '@/components/BaseModal.vue'
import { errorMessage, http } from '@/lib/http'
import { formatBytes, formatDay, reaches } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'
import { useConfirmStore } from '@/stores/confirm'
import { useUiStore } from '@/stores/ui'
import { useUploadsStore } from '@/stores/uploads'
import type { Crumb, DmsDocument, Folder, Paged, Wrapped } from '@/types/api'

/**
 * The file browser: the workspace's top-level folders at `/`, and inside a
 * folder its subfolders and documents. Buttons follow the caller's permission
 * on the folder; the API refuses whatever they may not do.
 */
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const ui = useUiStore()
const confirm = useConfirmStore()
const uploads = useUploadsStore()

const folderId = computed(() => (route.params.folder === undefined ? null : String(route.params.folder)))

const folder = ref<Folder | null>(null)
const crumbs = ref<Crumb[]>([])
const folders = ref<Folder[]>([])
const documents = ref<DmsDocument[]>([])
const page = ref(1)
const total = ref(0)
const perPage = ref(50)
const loading = ref(true)

const naming = ref<'create' | 'rename' | null>(null)
const name = ref('')
const uploading = ref(false)
const file = ref<File | null>(null)
const title = ref('')

const mayManage = computed(() => (folderId.value === null ? auth.isAdmin : reaches(folder.value?.permission, 'manage')))
const mayUpload = computed(() => folderId.value !== null && reaches(folder.value?.permission, 'upload'))

async function load(): Promise<void> {
    loading.value = true

    try {
        if (folderId.value === null) {
            folder.value = null
            crumbs.value = []
            documents.value = []
            total.value = 0
            const { data } = await http.get<Wrapped<Folder[]>>('/dms/folders')
            folders.value = data.data

            return
        }

        const shown = await http.get<Wrapped<Folder> & { breadcrumbs: Crumb[] }>(`/dms/folders/${folderId.value}`)
        folder.value = shown.data.data
        crumbs.value = shown.data.breadcrumbs

        const [children, docs] = await Promise.all([
            http.get<Wrapped<Folder[]>>('/dms/folders', { params: { parent_id: folderId.value } }),
            http.get<Paged<DmsDocument>>(`/dms/folders/${folderId.value}/documents`, { params: { page: page.value } }),
        ])

        folders.value = children.data.data
        documents.value = docs.data.data
        total.value = docs.data.meta.total
        perPage.value = docs.data.meta.per_page
    } catch (caught) {
        ui.toast(errorMessage(caught, 'That folder could not be opened.'), 'error')
        await router.replace({ name: 'files' })
    } finally {
        loading.value = false
    }
}

function openNaming(mode: 'create' | 'rename'): void {
    naming.value = mode
    name.value = mode === 'rename' ? (folder.value?.name ?? '') : ''
}

async function saveName(): Promise<void> {
    try {
        if (naming.value === 'rename' && folderId.value !== null) {
            await http.put(`/dms/folders/${folderId.value}`, { name: name.value })
        } else {
            await http.post('/dms/folders', { name: name.value, parent_id: folderId.value })
        }

        naming.value = null
        await load()
    } catch (caught) {
        ui.toast(errorMessage(caught), 'error')
    }
}

async function removeFolder(): Promise<void> {
    const ok = await confirm.ask({
        title: 'Remove this folder?',
        body: 'Only an empty folder can be removed. Documents inside must be moved to the recycle bin first.',
        confirmLabel: 'Remove folder',
        danger: true,
    })

    if (! ok || folderId.value === null) {
        return
    }

    try {
        await http.delete(`/dms/folders/${folderId.value}`)
        ui.toast('Folder removed.', 'success')
        await router.push(folder.value?.parent_id ? { name: 'folder', params: { folder: folder.value.parent_id } } : { name: 'files' })
    } catch (caught) {
        ui.toast(errorMessage(caught), 'error')
    }
}

function pick(event: Event): void {
    file.value = (event.target as HTMLInputElement).files?.[0] ?? null
}

function upload(): void {
    if (file.value === null || folderId.value === null) {
        return
    }

    uploads.enqueue(folderId.value, file.value, { title: title.value })
    ui.toast(`Uploading ${file.value.name}`, 'info')
    uploading.value = false
    file.value = null
    title.value = ''
}

watch(() => uploads.completed, () => {
    if (uploads.completedFolderId === folderId.value) {
        void load()
    }
})

watch(folderId, () => {
    page.value = 1
    void load()
}, { immediate: true })

function setPage(next: number): void {
    page.value = next
    void load()
}

const trail = computed(() => [
    { label: 'Files', to: folderId.value === null ? undefined : { name: 'files' } },
    ...crumbs.value.map((crumb, index) => ({
        label: crumb.name,
        to: index === crumbs.value.length - 1 ? undefined : { name: 'folder', params: { folder: crumb.id } },
    })),
])
</script>

<template>
    <div>
        <AppBreadcrumb :crumbs="trail" />

        <section class="glass-panel p-6">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-[18px] font-extrabold">{{ folder?.name ?? 'Files' }}</h1>

                <div class="flex flex-wrap gap-2">
                    <button v-if="mayManage" class="btn btn-ghost" type="button" @click="openNaming('create')">
                        <FolderPlus :size="14" aria-hidden="true" /> New folder
                    </button>
                    <button v-if="mayUpload" class="btn btn-primary" type="button" @click="uploading = true">
                        <Upload :size="14" aria-hidden="true" /> Upload
                    </button>
                    <button v-if="mayManage && folderId" class="btn btn-ghost" type="button" @click="openNaming('rename')">
                        <Pencil :size="14" aria-hidden="true" /> Rename
                    </button>
                    <button v-if="mayManage && folderId" class="btn btn-ghost text-danger" type="button" @click="removeFolder">
                        <Trash2 :size="14" aria-hidden="true" /> Remove
                    </button>
                </div>
            </div>

            <p v-if="loading" class="text-[13px] text-slate-500">Loading…</p>

            <template v-else>
                <div v-if="folders.length > 0" class="folder-grid mb-6">
                    <RouterLink
                        v-for="child in folders"
                        :key="child.id"
                        class="folder-card"
                        :to="{ name: 'folder', params: { folder: child.id } }"
                    >
                        <span class="folder-icon" style="background: linear-gradient(135deg, #6366f1, #8b5cf6)">
                            <FileText :size="20" aria-hidden="true" />
                        </span>
                        <span>
                            <span class="folder-name block">{{ child.name }}</span>
                            <span class="folder-meta">Folder</span>
                        </span>
                    </RouterLink>
                </div>

                <ul v-if="documents.length > 0" class="flex flex-col gap-1">
                    <li v-for="document in documents" :key="document.id">
                        <RouterLink
                            class="flex items-center gap-4 rounded-xl p-3 transition hover:bg-black/[0.04] dark:hover:bg-white/5"
                            :to="{ name: 'document', params: { document: document.id } }"
                        >
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-primary/15 text-primary">
                                <FileText :size="17" aria-hidden="true" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-[13.5px] font-semibold">{{ document.title }}</span>
                                <span class="block truncate font-mono text-[11.5px] text-slate-500">
                                    {{ document.current_version?.file_name }}
                                </span>
                            </span>
                            <span class="hidden shrink-0 text-right text-[12px] text-slate-500 sm:block">
                                {{ document.current_version ? formatBytes(document.current_version.file_size) : '' }}
                                <span class="block">{{ formatDay(document.updated_at) }}</span>
                            </span>
                        </RouterLink>
                    </li>
                </ul>

                <p
                    v-if="folders.length === 0 && documents.length === 0"
                    class="py-8 text-center text-[13px] text-slate-500"
                >
                    <template v-if="folderId === null && ! auth.isAdmin">
                        Nothing has been shared with you yet.
                    </template>
                    <template v-else-if="folderId === null">
                        Create a folder to get started.
                    </template>
                    <template v-else>This folder is empty.</template>
                </p>

                <AppPagination
                    v-if="folderId !== null && total > perPage"
                    :page="page"
                    :per-page="perPage"
                    :total="total"
                    @update:page="setPage"
                />
            </template>
        </section>

        <AssignmentPanel v-if="mayManage && folderId" :key="folderId" class="mt-6" scope="folders" :id="folderId" />

        <BaseModal :open="naming !== null" :title="naming === 'rename' ? 'Rename folder' : 'New folder'" @close="naming = null">
            <form class="flex flex-col gap-4" @submit.prevent="saveName">
                <div>
                    <label class="mb-1.5 block text-[13px] font-medium" for="folder-name">Name</label>
                    <input id="folder-name" v-model="name" class="field" required maxlength="200" autofocus>
                </div>
                <div class="flex justify-end gap-2">
                    <button class="btn btn-ghost" type="button" @click="naming = null">Cancel</button>
                    <button class="btn btn-primary" type="submit">Save</button>
                </div>
            </form>
        </BaseModal>

        <BaseModal :open="uploading" title="Upload a document" @close="uploading = false">
            <form class="flex flex-col gap-4" @submit.prevent="upload">
                <div>
                    <label class="mb-1.5 block text-[13px] font-medium" for="file">File</label>
                    <input id="file" class="field" type="file" required @change="pick">
                </div>
                <div>
                    <label class="mb-1.5 block text-[13px] font-medium" for="title">Title (optional)</label>
                    <input id="title" v-model="title" class="field" placeholder="Uses the file name">
                </div>
                <div class="flex justify-end gap-2">
                    <button class="btn btn-ghost" type="button" @click="uploading = false">Cancel</button>
                    <button class="btn btn-primary" type="submit">Upload</button>
                </div>
            </form>
        </BaseModal>
    </div>
</template>
