<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { errorMessage, http } from '@/lib/http'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import type { AssignmentRow, Member, Wrapped } from '@/types/api'

/**
 * Who may open this folder or document, beyond owners and admins (who reach
 * everything). Only drawn for someone who may manage it.
 */
const props = defineProps<{ scope: 'folders' | 'documents'; id: string }>()

const ui = useUiStore()
const auth = useAuthStore()

const rows = ref<AssignmentRow[]>([])
const members = ref<Member[]>([])
const loading = ref(true)
const busy = ref(false)
const open = ref(false)
const draft = ref({ user_id: '', permission: 'view' })

const ranks = [
    { value: 'view', label: 'View' },
    { value: 'upload', label: 'View and upload' },
    { value: 'edit', label: 'Edit' },
    { value: 'manage', label: 'Manage' },
]

function person(userId: string): Member | undefined {
    return members.value.find((member) => member.user_id === userId)
}

function rankLabel(value: string): string {
    return ranks.find((rank) => rank.value === value)?.label ?? value
}

async function load(): Promise<void> {
    try {
        const [assigned, people] = await Promise.all([
            http.get<Wrapped<AssignmentRow[]>>(`/dms/${props.scope}/${props.id}/assignments`),
            http.get<Wrapped<Member[]>>(`/dms/workspaces/${auth.workspaceId}/members`),
        ])
        rows.value = assigned.data.data
        members.value = people.data.data
    } catch {
        rows.value = []
    } finally {
        loading.value = false
    }
}

async function grant(): Promise<void> {
    if (draft.value.user_id === '') {
        ui.toast('Choose a person first.', 'error')

        return
    }

    busy.value = true

    try {
        await http.post(`/dms/${props.scope}/${props.id}/assignments`, { ...draft.value })
        ui.toast('Access granted.', 'success')
        draft.value = { user_id: '', permission: 'view' }
        open.value = false
        await load()
    } catch (caught) {
        ui.toast(errorMessage(caught), 'error')
    } finally {
        busy.value = false
    }
}

async function revoke(row: AssignmentRow): Promise<void> {
    try {
        await http.delete(`/dms/${props.scope}/${props.id}/assignments/${row.user_id}`)
        ui.toast('Access removed.', 'success')
        await load()
    } catch (caught) {
        ui.toast(errorMessage(caught), 'error')
    }
}

onMounted(load)
</script>

<template>
    <section class="glass-panel p-6">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-[15px] font-bold">People</h2>
                <p class="mt-1 text-[13px] text-slate-500">
                    <template v-if="props.scope === 'folders'">
                        Access to this folder, its subfolders and the documents in them.
                    </template>
                    <template v-else>Access to this document only.</template>
                </p>
            </div>

            <button class="btn btn-ghost" type="button" @click="open = ! open">
                {{ open ? 'Cancel' : 'Give access' }}
            </button>
        </div>

        <form v-if="open" class="mb-5 grid gap-4 sm:grid-cols-2" @submit.prevent="grant">
            <div>
                <label class="mb-1.5 block text-[13px] font-medium" for="person">Person</label>
                <select id="person" v-model="draft.user_id" class="field" required>
                    <option value="" disabled>Choose a member…</option>
                    <option v-for="member in members" :key="member.user_id" :value="member.user_id">
                        {{ member.name ?? member.email }}
                    </option>
                </select>
            </div>

            <div>
                <label class="mb-1.5 block text-[13px] font-medium" for="rank">They may</label>
                <select id="rank" v-model="draft.permission" class="field">
                    <option v-for="rank in ranks" :key="rank.value" :value="rank.value">{{ rank.label }}</option>
                </select>
            </div>

            <div class="sm:col-span-2">
                <button class="btn btn-primary" type="submit" :disabled="busy">
                    {{ busy ? 'Granting…' : 'Grant access' }}
                </button>
            </div>
        </form>

        <p v-if="loading" class="text-[13px] text-slate-500">Loading…</p>

        <p v-else-if="rows.length === 0" class="text-[13px] text-slate-500">
            Nobody is assigned here yet. Workspace owners and admins reach everything through their role.
        </p>

        <ul v-else class="flex flex-col gap-2">
            <li
                v-for="row in rows"
                :key="row.user_id"
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-black/5 p-3 dark:border-white/10"
            >
                <span class="min-w-0">
                    <span class="block truncate text-[13px] font-medium">
                        {{ person(row.user_id)?.name ?? 'Former member' }}
                    </span>
                    <span class="block truncate text-[11.5px] text-slate-500">{{ person(row.user_id)?.email }}</span>
                </span>

                <span class="flex items-center gap-3">
                    <span class="rounded-full bg-black/5 px-2.5 py-1 text-[11px] font-bold dark:bg-white/10">
                        {{ rankLabel(row.permission) }}
                    </span>
                    <button class="btn btn-ghost text-danger" type="button" @click="revoke(row)">Remove</button>
                </span>
            </li>
        </ul>
    </section>
</template>
