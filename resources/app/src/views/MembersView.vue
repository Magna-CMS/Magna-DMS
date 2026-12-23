<script setup lang="ts">
import { UserPlus } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'

import AppBreadcrumb from '@/components/AppBreadcrumb.vue'
import BaseModal from '@/components/BaseModal.vue'
import { errorMessage, http } from '@/lib/http'
import { useAuthStore } from '@/stores/auth'
import { useConfirmStore } from '@/stores/confirm'
import { useUiStore } from '@/stores/ui'
import type { Member, Role, Wrapped } from '@/types/api'

/**
 * Who is in the workspace. Everyone may look; owners and admins add people and
 * change roles, and only an owner hands out the owner role.
 */
const auth = useAuthStore()
const ui = useUiStore()
const confirm = useConfirmStore()

const members = ref<Member[]>([])
const loading = ref(true)
const adding = ref(false)
const draft = ref<{ email: string; role: Role }>({ email: '', role: 'member' })

const base = computed(() => `/dms/workspaces/${auth.workspaceId}/members`)
const isOwner = computed(() => auth.role === 'owner')

const roles = computed<{ value: Role; label: string }[]>(() => [
    ...(isOwner.value ? [{ value: 'owner' as Role, label: 'Owner' }] : []),
    { value: 'admin', label: 'Admin' },
    { value: 'member', label: 'Member' },
])

function mayChange(member: Member): boolean {
    return auth.isAdmin && (member.role !== 'owner' || isOwner.value)
}

async function load(): Promise<void> {
    try {
        const { data } = await http.get<Wrapped<Member[]>>(base.value)
        members.value = data.data
    } catch (caught) {
        ui.toast(errorMessage(caught), 'error')
    } finally {
        loading.value = false
    }
}

async function add(): Promise<void> {
    try {
        await http.post(base.value, draft.value)
        ui.toast('Member added.', 'success')
        adding.value = false
        draft.value = { email: '', role: 'member' }
        await load()
    } catch (caught) {
        ui.toast(errorMessage(caught), 'error')
    }
}

async function changeRole(member: Member, event: Event): Promise<void> {
    try {
        await http.put(`${base.value}/${member.user_id}`, { role: (event.target as HTMLSelectElement).value })
        ui.toast('Role updated.', 'success')
    } catch (caught) {
        ui.toast(errorMessage(caught), 'error')
    }

    await load()
}

async function remove(member: Member): Promise<void> {
    const ok = await confirm.ask({
        title: `Remove ${member.name ?? member.email}?`,
        body: 'They lose access to every file in this workspace.',
        confirmLabel: 'Remove',
        danger: true,
    })

    if (! ok) {
        return
    }

    try {
        await http.delete(`${base.value}/${member.user_id}`)
        ui.toast('Member removed.', 'success')
        await load()
    } catch (caught) {
        ui.toast(errorMessage(caught), 'error')
    }
}

onMounted(load)
</script>

<template>
    <div>
        <AppBreadcrumb :crumbs="[{ label: 'Files', to: { name: 'files' } }, { label: 'People' }]" />

        <section class="glass-panel p-6">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-[18px] font-extrabold">People in {{ auth.current?.name }}</h1>
                <button v-if="auth.isAdmin" class="btn btn-primary" type="button" @click="adding = true">
                    <UserPlus :size="14" aria-hidden="true" /> Add a person
                </button>
            </div>

            <p v-if="loading" class="text-[13px] text-slate-500">Loading…</p>

            <ul v-else class="flex flex-col gap-2">
                <li
                    v-for="member in members"
                    :key="member.user_id"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-black/5 p-3 dark:border-white/10"
                >
                    <span class="min-w-0">
                        <span class="block truncate text-[13.5px] font-semibold">{{ member.name ?? 'Unknown' }}</span>
                        <span class="block truncate text-[12px] text-slate-500">{{ member.email }}</span>
                    </span>

                    <span class="flex items-center gap-3">
                        <select
                            v-if="mayChange(member)"
                            class="field w-auto py-1.5 text-[12.5px]"
                            :value="member.role"
                            :aria-label="`Role of ${member.name ?? member.email}`"
                            @change="changeRole(member, $event)"
                        >
                            <option v-for="role in roles" :key="role.value" :value="role.value">{{ role.label }}</option>
                        </select>
                        <span v-else class="rounded-full bg-black/5 px-2.5 py-1 text-[11px] font-bold capitalize dark:bg-white/10">
                            {{ member.role }}
                        </span>

                        <button v-if="mayChange(member)" class="btn btn-ghost text-danger" type="button" @click="remove(member)">Remove</button>
                    </span>
                </li>
            </ul>
        </section>

        <BaseModal :open="adding" title="Add a person" @close="adding = false">
            <form class="flex flex-col gap-4" @submit.prevent="add">
                <div>
                    <label class="mb-1.5 block text-[13px] font-medium" for="m-email">Email</label>
                    <input id="m-email" v-model="draft.email" class="field" type="email" required placeholder="name@example.com">
                    <p class="mt-1.5 text-[11.5px] text-slate-500">They need an account on this site already.</p>
                </div>
                <div>
                    <label class="mb-1.5 block text-[13px] font-medium" for="m-role">Role</label>
                    <select id="m-role" v-model="draft.role" class="field">
                        <option v-for="role in roles" :key="role.value" :value="role.value">{{ role.label }}</option>
                    </select>
                    <p class="mt-1.5 text-[11.5px] text-slate-500">
                        Owners and admins reach everything. Members see only the folders and documents shared with them.
                    </p>
                </div>
                <div class="flex justify-end gap-2">
                    <button class="btn btn-ghost" type="button" @click="adding = false">Cancel</button>
                    <button class="btn btn-primary" type="submit">Add</button>
                </div>
            </form>
        </BaseModal>
    </div>
</template>
