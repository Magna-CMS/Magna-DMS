<script setup lang="ts">
import { Download, History, Trash2, Upload } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import AppBreadcrumb from '@/components/AppBreadcrumb.vue'
import AssignmentPanel from '@/components/AssignmentPanel.vue'
import BaseModal from '@/components/BaseModal.vue'
import DocumentPreview from '@/components/DocumentPreview.vue'
import { errorMessage, http } from '@/lib/http'
import { formatBytes, formatDateTime, reaches } from '@/lib/format'
import { useConfirmStore } from '@/stores/confirm'
import { useUiStore } from '@/stores/ui'
import type { Crumb, DmsDocument, DocumentVersion, Wrapped } from '@/types/api'

const route = useRoute()
const router = useRouter()
const ui = useUiStore()
const confirm = useConfirmStore()

const documentId = computed(() => String(route.params.document))

const item = ref<DmsDocument | null>(null)
const crumbs = ref<Crumb[]>([])
const versions = ref<DocumentVersion[]>([])
const loading = ref(true)

const editing = ref(false)
const draft = ref({ title: '', description: '' })
const adding = ref(false)
const newFile = ref<File | null>(null)
const summary = ref('')
const busy = ref(false)

const mayEdit = computed(() => reaches(item.value?.permission, 'edit'))
const mayUpload = computed(() => reaches(item.value?.permission, 'upload'))
const mayManage = computed(() => reaches(item.value?.permission, 'manage'))

async function load(): Promise<void> {
    try {
        const [shown, history] = await Promise.all([
            http.get<Wrapped<DmsDocument> & { breadcrumbs: Crumb[] }>(`/dms/documents/${documentId.value}`),
            http.get<Wrapped<DocumentVersion[]>>(`/dms/documents/${documentId.value}/versions`),
        ])

        item.value = shown.data.data
        crumbs.value = shown.data.breadcrumbs
        versions.value = history.data.data
    } catch (caught) {
        ui.toast(errorMessage(caught, 'That document could not be opened.'), 'error')
        await router.replace({ name: 'files' })
    } finally {
        loading.value = false
    }
}

async function download(version?: DocumentVersion): Promise<void> {
    try {
        const response = await http.get(`/dms/documents/${documentId.value}/download`, {
            responseType: 'blob',
            params: version === undefined ? {} : { version: version.version_number },
        })
        const url = URL.createObjectURL(response.data as Blob)
        const link = document.createElement('a')

        link.href = url
        link.download = (version ?? item.value?.current_version)?.file_name ?? 'download'
        link.click()
        URL.revokeObjectURL(url)
    } catch (caught) {
        ui.toast(errorMessage(caught, 'That file could not be downloaded.'), 'error')
    }
}

function startEditing(): void {
    draft.value = { title: item.value?.title ?? '', description: item.value?.description ?? '' }
    editing.value = true
}

async function save(): Promise<void> {
    busy.value = true

    try {
        await http.put(`/dms/documents/${documentId.value}`, draft.value)
        editing.value = false
        await load()
    } catch (caught) {
        ui.toast(errorMessage(caught), 'error')
    } finally {
        busy.value = false
    }
}

function pick(event: Event): void {
    newFile.value = (event.target as HTMLInputElement).files?.[0] ?? null
}

async function addVersion(): Promise<void> {
    if (newFile.value === null) {
        return
    }

    busy.value = true

    try {
        const form = new FormData()
        form.append('file', newFile.value)

        if (summary.value !== '') {
            form.append('change_summary', summary.value)
        }

        await http.post(`/dms/documents/${documentId.value}/versions`, form)
        ui.toast('New version uploaded.', 'success')
        adding.value = false
        newFile.value = null
        summary.value = ''
        await load()
    } catch (caught) {
        ui.toast(errorMessage(caught), 'error')
    } finally {
        busy.value = false
    }
}

async function remove(): Promise<void> {
    const ok = await confirm.ask({
        title: 'Move to the recycle bin?',
        body: 'An owner or admin can restore it from the recycle bin.',
        confirmLabel: 'Move to recycle bin',
        danger: true,
    })

    if (! ok) {
        return
    }

    try {
        await http.delete(`/dms/documents/${documentId.value}`)
        ui.toast('Moved to the recycle bin.', 'success')
        await router.push({ name: 'folder', params: { folder: item.value?.folder_id ?? '' } })
    } catch (caught) {
        ui.toast(errorMessage(caught), 'error')
    }
}

onMounted(load)

const trail = computed(() => [
    { label: 'Files', to: { name: 'files' } },
    ...crumbs.value.map((crumb) => ({ label: crumb.name, to: { name: 'folder', params: { folder: crumb.id } } })),
    { label: item.value?.title ?? 'Document' },
])
</script>

<template>
    <div v-if="item">
        <AppBreadcrumb :crumbs="trail" />

        <section class="glass-panel mb-6 p-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <h1 class="text-[20px] font-extrabold">{{ item.title }}</h1>
                    <p v-if="item.description" class="mt-2 max-w-2xl whitespace-pre-line text-[13.5px]" style="color: var(--text-muted)">
                        {{ item.description }}
                    </p>
                    <p v-if="item.current_version" class="mt-3 font-mono text-[12px] text-slate-500">
                        {{ item.current_version.file_name }} · {{ formatBytes(item.current_version.file_size) }}
                        · v{{ item.current_version.version_number }}
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <button class="btn btn-primary" type="button" @click="download()">
                        <Download :size="14" aria-hidden="true" /> Download
                    </button>
                    <button v-if="mayUpload" class="btn btn-ghost" type="button" @click="adding = true">
                        <Upload :size="14" aria-hidden="true" /> New version
                    </button>
                    <button v-if="mayEdit" class="btn btn-ghost" type="button" @click="startEditing">Edit details</button>
                    <button v-if="mayEdit" class="btn btn-ghost text-danger" type="button" @click="remove">
                        <Trash2 :size="14" aria-hidden="true" /> Delete
                    </button>
                </div>
            </div>
        </section>

        <DocumentPreview class="mb-6" :document-id="item.id" :version="item.current_version" />

        <section class="glass-panel mb-6 p-6">
            <h2 class="mb-4 flex items-center gap-2 text-[15px] font-bold">
                <History :size="16" aria-hidden="true" /> Version history
            </h2>

            <ul class="flex flex-col gap-2">
                <li
                    v-for="version in versions"
                    :key="version.id"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-black/5 p-3 dark:border-white/10"
                >
                    <span class="min-w-0">
                        <span class="block text-[13px] font-semibold">
                            Version {{ version.version_number }}
                            <span v-if="version.id === item.current_version?.id" class="ml-2 text-[11px] font-bold text-success">Current</span>
                        </span>
                        <span class="block truncate text-[12px] text-slate-500">
                            {{ version.file_name }} · {{ formatBytes(version.file_size) }} · {{ formatDateTime(version.created_at) }}
                        </span>
                        <span v-if="version.change_summary" class="block text-[12px] text-slate-500">{{ version.change_summary }}</span>
                    </span>
                    <button class="btn btn-ghost" type="button" @click="download(version)">
                        <Download :size="14" aria-hidden="true" /> Download
                    </button>
                </li>
            </ul>
        </section>

        <AssignmentPanel v-if="mayManage" scope="documents" :id="item.id" />

        <BaseModal :open="editing" title="Edit details" @close="editing = false">
            <form class="flex flex-col gap-4" @submit.prevent="save">
                <div>
                    <label class="mb-1.5 block text-[13px] font-medium" for="doc-title">Title</label>
                    <input id="doc-title" v-model="draft.title" class="field" required maxlength="250">
                </div>
                <div>
                    <label class="mb-1.5 block text-[13px] font-medium" for="doc-desc">Description</label>
                    <textarea id="doc-desc" v-model="draft.description" class="field" rows="4" />
                </div>
                <div class="flex justify-end gap-2">
                    <button class="btn btn-ghost" type="button" @click="editing = false">Cancel</button>
                    <button class="btn btn-primary" type="submit" :disabled="busy">Save</button>
                </div>
            </form>
        </BaseModal>

        <BaseModal :open="adding" title="Upload a new version" @close="adding = false">
            <form class="flex flex-col gap-4" @submit.prevent="addVersion">
                <div>
                    <label class="mb-1.5 block text-[13px] font-medium" for="v-file">File</label>
                    <input id="v-file" class="field" type="file" required @change="pick">
                </div>
                <div>
                    <label class="mb-1.5 block text-[13px] font-medium" for="v-note">What changed? (optional)</label>
                    <input id="v-note" v-model="summary" class="field" maxlength="500">
                </div>
                <div class="flex justify-end gap-2">
                    <button class="btn btn-ghost" type="button" @click="adding = false">Cancel</button>
                    <button class="btn btn-primary" type="submit" :disabled="busy">{{ busy ? 'Uploading…' : 'Upload' }}</button>
                </div>
            </form>
        </BaseModal>
    </div>

    <p v-else-if="loading" class="text-[13px] text-slate-500">Loading…</p>
</template>
