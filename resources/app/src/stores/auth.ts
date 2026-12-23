import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

import { http, mintToken, setWorkspace, signIn } from '@/lib/http'
import type { Me, Role, Wrapped } from '@/types/api'

const WORKSPACE_KEY = 'magna-dms.workspace'

/**
 * Who is signed in and which workspace they are working in.
 *
 * The role decides which buttons are drawn; the API is what actually refuses
 * what a person may not do.
 */
export const useAuthStore = defineStore('auth', () => {
    const me = ref<Me | null>(null)
    const ready = ref(false)
    const failed = ref(false)
    const workspaceId = ref<string | null>(null)

    const user = computed(() => me.value?.user ?? null)
    const workspaces = computed(() => me.value?.workspaces ?? [])
    const current = computed(() => workspaces.value.find((w) => w.id === workspaceId.value) ?? null)
    const role = computed<Role | null>(() => current.value?.role ?? null)
    const isAdmin = computed(() => role.value === 'owner' || role.value === 'admin')

    async function load(): Promise<boolean> {
        const minted = await mintToken()

        if (minted === 'signed-out') {
            signIn()

            return false
        }

        if (minted === 'error') {
            failed.value = true

            return false
        }

        await refresh()
        ready.value = true

        return true
    }

    async function refresh(): Promise<void> {
        const remembered = localStorage.getItem(WORKSPACE_KEY)

        // Ask without a workspace header first: the server answers with the
        // oldest membership, and we only override it with one the user is in.
        setWorkspace(null)
        const { data } = await http.get<Wrapped<Me>>('/dms/me')
        me.value = data.data

        const known = data.data.workspaces.some((w) => w.id === remembered)
        workspaceId.value = known ? remembered : data.data.current_workspace_id
        setWorkspace(workspaceId.value)
    }

    function switchWorkspace(id: string): void {
        workspaceId.value = id
        localStorage.setItem(WORKSPACE_KEY, id)
        setWorkspace(id)
    }

    return { me, ready, failed, workspaceId, user, workspaces, current, role, isAdmin, load, refresh, switchWorkspace }
})
