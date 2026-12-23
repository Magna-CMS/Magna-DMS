import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

import { errorMessage, http } from '@/lib/http'
import type { DmsDocument, Wrapped } from '@/types/api'

/**
 * Uploads in flight.
 *
 * A store rather than state inside the upload form, because the transfer has to
 * outlive the dialog. A 100 MB contract on an office connection takes minutes,
 * and until this existed the dialog had to stay open for all of them — one modal
 * pinning the whole portal open while somebody watched a spinner.
 *
 * The file is kept on the job so a failure can be retried without asking the
 * person to find it on disk again. That costs memory for the duration, which is
 * the right trade against making them re-pick a file the browser already read.
 */
export type UploadStatus = 'uploading' | 'done' | 'failed'

export interface UploadJob {
    id: string
    folderId: string
    fileName: string
    size: number
    /** Whole percent, 0–100. Stays at 0 until the first progress event. */
    progress: number
    status: UploadStatus
    error: string | null
    refNo: string | null
    documentId: string | null
    /** Kept for a retry — see the note above. */
    file: File
    meta: Record<string, string>
}

export const useUploadsStore = defineStore('uploads', () => {
    const jobs = ref<UploadJob[]>([])

    /**
     * Bumped every time an upload lands, with the folder it landed in.
     *
     * A screen showing that folder watches this and reloads. An event bus would
     * do the same thing with more machinery, and the folder screen may not even
     * be mounted by the time the transfer finishes.
     */
    const completed = ref(0)
    const completedFolderId = ref<string | null>(null)

    const active = computed(() => jobs.value.filter((job) => job.status === 'uploading'))
    const failed = computed(() => jobs.value.filter((job) => job.status === 'failed'))

    /** What the sidebar shows: anything in flight, and anything that went wrong. */
    const visible = computed(() =>
        jobs.value.filter((job) => job.status === 'uploading' || job.status === 'failed'),
    )

    /** One overall figure for the widget's heading while several are running. */
    const overallProgress = computed(() => {
        const running = active.value

        if (running.length === 0) {
            return 0
        }

        const total = running.reduce((sum, job) => sum + job.size, 0)

        if (total === 0) {
            return 0
        }

        const sent = running.reduce((sum, job) => sum + (job.size * job.progress) / 100, 0)

        return Math.round((sent / total) * 100)
    })

    function enqueue(folderId: string, file: File, meta: Record<string, string>): string {
        // crypto.randomUUID is available on every secure origin, which the portal
        // now always is — the app is only installable over HTTPS.
        const id = crypto.randomUUID()

        jobs.value.push({
            id,
            folderId,
            fileName: file.name,
            size: file.size,
            progress: 0,
            status: 'uploading',
            error: null,
            refNo: null,
            documentId: null,
            file,
            meta,
        })

        void send(id)

        return id
    }

    async function send(id: string): Promise<void> {
        const job = jobs.value.find((entry) => entry.id === id)

        if (job === undefined) {
            return
        }

        job.status = 'uploading'
        job.progress = 0
        job.error = null

        const form = new FormData()
        form.append('file', job.file)

        for (const [key, value] of Object.entries(job.meta)) {
            if (value !== '') {
                form.append(key, value)
            }
        }

        try {
            const { data } = await http.post<Wrapped<DmsDocument>>(
                `/dms/folders/${job.folderId}/documents`,
                form,
                {
                    onUploadProgress: (event) => {
                        // `total` is absent on some proxies; without it there is
                        // no percentage to show, so the bar stays where it was
                        // rather than jumping about.
                        if (event.total === undefined || event.total === 0) {
                            return
                        }

                        job.progress = Math.min(100, Math.round((event.loaded / event.total) * 100))
                    },
                },
            )

            job.status = 'done'
            job.progress = 100
            job.refNo = null
            job.documentId = data.data.id

            completedFolderId.value = job.folderId
            completed.value++

            // A finished upload leaves the sidebar on its own: the document is in
            // the list behind it, which is better proof than a green row.
            window.setTimeout(() => forget(id), 6000)
        } catch (caught) {
            job.status = 'failed'
            job.error = errorMessage(caught, 'That upload failed.')
        }
    }

    /** Try a failed job again with the same file and the same metadata. */
    async function retry(id: string): Promise<void> {
        await send(id)
    }

    function forget(id: string): void {
        jobs.value = jobs.value.filter((job) => job.id !== id)
    }

    function forgetFailed(): void {
        jobs.value = jobs.value.filter((job) => job.status !== 'failed')
    }

    return {
        jobs,
        active,
        failed,
        visible,
        overallProgress,
        completed,
        completedFolderId,
        enqueue,
        retry,
        forget,
        forgetFailed,
    }
})
