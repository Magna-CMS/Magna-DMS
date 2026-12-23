<script setup lang="ts">
import { AlertCircle, Loader2, X } from 'lucide-vue-next'

import { useUploadsStore } from '@/stores/uploads'

/** Uploads in flight, so a large file never pins a dialog open. */
const uploads = useUploadsStore()
</script>

<template>
    <div v-if="uploads.visible.length > 0" class="glass-panel fixed bottom-5 left-24 z-[500] w-80 p-3" style="background: var(--glass-bg-solid)">
        <ul class="flex flex-col gap-2">
            <li v-for="job in uploads.visible" :key="job.id" class="text-[12.5px]">
                <div class="flex items-center gap-2">
                    <Loader2 v-if="job.status === 'uploading'" :size="14" class="animate-spin text-primary" aria-hidden="true" />
                    <AlertCircle v-else :size="14" class="text-danger" aria-hidden="true" />
                    <span class="min-w-0 flex-1 truncate font-medium">{{ job.fileName }}</span>
                    <button
                        v-if="job.status === 'failed'"
                        class="text-[11.5px] font-bold text-primary"
                        type="button"
                        @click="uploads.retry(job.id)"
                    >
                        Retry
                    </button>
                    <button v-if="job.status === 'failed'" type="button" aria-label="Dismiss" @click="uploads.forget(job.id)">
                        <X :size="13" aria-hidden="true" />
                    </button>
                </div>
                <div v-if="job.status === 'uploading'" class="storage-bar-track mt-1.5">
                    <div class="storage-bar-fill" :style="{ width: job.progress + '%' }" />
                </div>
                <p v-else class="mt-1 text-danger">{{ job.error }}</p>
            </li>
        </ul>
    </div>
</template>
