<script setup lang="ts">
import { Download, Eye, FileQuestion, Loader2 } from 'lucide-vue-next'
import { computed, onUnmounted, ref, watch } from 'vue'

import { errorMessage, http } from '@/lib/http'
import { useUiStore } from '@/stores/ui'
import type { DocumentVersion } from '@/types/api'

/**
 * Reading a document without leaving the portal.
 *
 * ## Why this is an allowlist and not "render whatever came back"
 *
 * A blob: URL runs on the origin that created it. So an uploaded .html or .svg,
 * shown in an iframe, would execute its own script *as the portal*: it could
 * read the repository through the API for as long as the tab is open, and it
 * could ask /erp/auth/refresh for a token of its own. Anyone able to upload a
 * file could act as anyone who previewed it. Contracts arrive from outside the
 * company, which is exactly the position where that matters.
 *
 * Keeping the access token out of Web Storage narrows what such a script can
 * steal — see lib/http — but it does not close this hole, so this allowlist
 * still does the real work.
 *
 * Two rules keep it shut:
 *
 * 1. Only the kinds listed here are previewed at all. Everything else — Word,
 *    Excel, Photoshop, archives, and SVG — is a download.
 * 2. The MIME type is **ours**, never the one the file was uploaded with. The
 *    blob is built with the type this component decided on, so a file full of
 *    HTML previewed as text renders as text and nothing else.
 *
 * Anything not previewable says so plainly rather than showing an empty frame,
 * which is the state the client was seeing.
 */
const props = defineProps<{ documentId: string; version: DocumentVersion | null }>()

const ui = useUiStore()

type Kind = 'pdf' | 'image' | 'text' | 'none'

const blobUrl = ref<string | null>(null)
const textContent = ref<string | null>(null)
const loading = ref(false)
const open = ref(false)

/** Extension => the MIME we will hand the browser, whatever was uploaded. */
const PDF = ['pdf']
const IMAGES: Record<string, string> = {
    png: 'image/png',
    jpg: 'image/jpeg',
    jpeg: 'image/jpeg',
    gif: 'image/gif',
    webp: 'image/webp',
    bmp: 'image/bmp',
    avif: 'image/avif',
    // Deliberately not SVG: it is a script-capable document, not a picture.
}
const TEXT = ['txt', 'csv', 'tsv', 'md', 'log', 'json', 'xml', 'yml', 'yaml', 'ini']

const extension = computed(() => {
    const name = props.version?.file_name ?? ''
    const dot = name.lastIndexOf('.')

    return dot === -1 ? '' : name.slice(dot + 1).toLowerCase()
})

const kind = computed<Kind>(() => {
    if (props.version === null) {
        return 'none'
    }

    if (PDF.includes(extension.value)) {
        return 'pdf'
    }

    if (extension.value in IMAGES) {
        return 'image'
    }

    if (TEXT.includes(extension.value)) {
        return 'text'
    }

    return 'none'
})

/** A word for the thing, so the message can name it. */
const kindLabel = computed(() => (extension.value === '' ? 'This file' : `.${extension.value} files`))

function release(): void {
    if (blobUrl.value !== null) {
        URL.revokeObjectURL(blobUrl.value)
        blobUrl.value = null
    }

    textContent.value = null
}

async function view(): Promise<void> {
    if (props.version === null || kind.value === 'none') {
        return
    }

    loading.value = true

    try {
        const response = await http.get(`/dms/documents/${props.documentId}/download`, {
            responseType: 'blob',
            params: { version: props.version.version_number },
        })

        const raw = response.data as Blob

        if (kind.value === 'text') {
            // Read as text rather than framed, so markup in the file is shown
            // rather than run.
            textContent.value = await raw.text()
        } else {
            const type = kind.value === 'pdf' ? 'application/pdf' : IMAGES[extension.value]

            // Rebuilt with our own type. The uploaded one is not trusted to
            // decide how the browser treats these bytes.
            blobUrl.value = URL.createObjectURL(new Blob([raw], { type }))
        }

        open.value = true
    } catch (caught) {
        ui.toast(errorMessage(caught, 'That file could not be opened.'), 'error')
    } finally {
        loading.value = false
    }
}

function close(): void {
    open.value = false
    release()
}

// A new version, or a different document, invalidates what is on screen.
watch(() => [props.documentId, props.version?.id], close)

onUnmounted(release)

defineExpose({ close })
</script>

<template>
    <section class="glass-panel p-6">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h2 class="text-[15px] font-bold">File</h2>
                <p v-if="props.version" class="mt-1 truncate text-[13px] text-slate-500">
                    {{ props.version.file_name }}
                    <span class="text-slate-400">
                        · {{ Math.max(1, Math.round(props.version.file_size / 1024)) }} KB
                        · version {{ props.version.version_number }}
                    </span>
                </p>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <button
                    v-if="kind !== 'none' && ! open"
                    class="btn-ghost"
                    type="button"
                    :disabled="loading"
                    @click="view"
                >
                    <Loader2 v-if="loading" :size="14" class="animate-spin" aria-hidden="true" />
                    <Eye v-else :size="14" aria-hidden="true" />
                    {{ loading ? 'Opening…' : 'View file' }}
                </button>

                <button v-if="open" class="btn-ghost" type="button" @click="close">Close</button>
            </div>
        </div>

        <!-- No file at all. Records imported or seeded without one land here,
             and an empty panel would read as a fault. -->
        <div
            v-if="props.version === null"
            class="flex items-start gap-3 rounded-xl border border-black/5 p-4 text-[13px] text-slate-500 dark:border-white/10"
        >
            <FileQuestion :size="20" class="mt-0.5 shrink-0" aria-hidden="true" />
            <span>
                No file is attached to this record. The contract details above are all there is —
                upload a file as a new version to give it one.
            </span>
        </div>

        <!-- Previewable, not yet opened. -->
        <p v-else-if="kind !== 'none' && ! open" class="text-[13px] text-slate-500">
            Opens here without downloading.
        </p>

        <!-- Not previewable. Say which kinds are, so it does not read as broken. -->
        <div
            v-else-if="kind === 'none'"
            class="flex items-start gap-3 rounded-xl border border-black/5 p-4 text-[13px] text-slate-500 dark:border-white/10"
        >
            <FileQuestion :size="20" class="mt-0.5 shrink-0" aria-hidden="true" />
            <span>
                {{ kindLabel }} cannot be shown here — download it and open it in the program that
                made it. PDFs, images and plain text open in the portal.
            </span>
        </div>

        <template v-else>
            <!-- Not `sandbox`ed, deliberately: the attribute blocks plugin
                 content, and Chromium's PDF viewer renders nothing inside a
                 sandboxed frame. The blob was rebuilt with the component's
                 own MIME, and script inside a PDF runs in the viewer, never
                 in this page. -->
            <iframe
                v-if="kind === 'pdf' && blobUrl"
                :src="blobUrl"
                class="h-[70vh] w-full rounded-xl border border-black/5 dark:border-white/10"
                title="Document preview"
            />

            <img
                v-else-if="kind === 'image' && blobUrl"
                :src="blobUrl"
                class="max-h-[70vh] w-auto rounded-xl border border-black/5 dark:border-white/10"
                alt="Document preview"
            >

            <!-- Interpolated, never v-html: whatever is in the file is text. -->
            <pre
                v-else-if="kind === 'text' && textContent !== null"
                class="max-h-[70vh] overflow-auto rounded-xl border border-black/5 p-4 font-mono text-[12px] leading-relaxed dark:border-white/10"
            >{{ textContent }}</pre>
        </template>

        <p v-if="props.version" class="mt-3 text-[11.5px] text-slate-500">
            <Download :size="11" class="inline" aria-hidden="true" />
            Every view and download is recorded against your name.
        </p>
    </section>
</template>
