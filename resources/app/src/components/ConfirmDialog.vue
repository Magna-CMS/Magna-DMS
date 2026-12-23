<script setup lang="ts">
import { AlertTriangle } from 'lucide-vue-next'

import BaseModal from '@/components/BaseModal.vue'
import { useConfirmStore } from '@/stores/confirm'

/**
 * The one confirmation dialog, mounted once in the shell.
 *
 * Every "are you sure" in the portal comes through here — see stores/confirm —
 * so they look the same and say the same kind of thing, instead of each screen
 * calling `window.confirm` and getting the browser's own box.
 *
 * Closing it any other way (Escape, the backdrop, the X) counts as "no", which
 * is the safe answer for every question it is used to ask.
 */
const confirm = useConfirmStore()
</script>

<template>
    <BaseModal
        :open="confirm.open"
        :title="confirm.request?.title ?? ''"
        @close="confirm.answer(false)"
    >
        <div class="flex flex-col gap-5">
            <div v-if="confirm.request?.body" class="flex gap-3">
                <span
                    v-if="confirm.request?.danger"
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-danger"
                    style="background: rgba(242, 73, 92, 0.14)"
                >
                    <AlertTriangle :size="18" aria-hidden="true" />
                </span>

                <p class="text-[13px]" style="color: var(--text-muted)">
                    {{ confirm.request.body }}
                </p>
            </div>

            <div class="flex justify-end gap-2">
                <button class="btn btn-ghost" type="button" @click="confirm.answer(false)">
                    {{ confirm.request?.cancelLabel ?? 'Cancel' }}
                </button>

                <button
                    class="btn btn-primary"
                    :class="{ 'is-danger': confirm.request?.danger }"
                    type="button"
                    @click="confirm.answer(true)"
                >
                    {{ confirm.request?.confirmLabel ?? 'Confirm' }}
                </button>
            </div>
        </div>
    </BaseModal>
</template>
