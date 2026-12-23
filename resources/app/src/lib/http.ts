import axios, { AxiosError } from 'axios'

/**
 * The portal's HTTP client.
 *
 * The bearer token lives in this module's closure, not in storage: script on the
 * page cannot read a closure variable, so a token kept here is not one an XSS
 * walks off with. It is minted by the server for the signed-in Magna session
 * (see PortalTokenController) and re-minted once if the API says it expired.
 */
export const http = axios.create({
    baseURL: '/api/v1',
    headers: { Accept: 'application/json' },
})

let token: string | null = null
let workspaceId: string | null = null
let refreshing: Promise<MintResult> | null = null

export function setWorkspace(id: string | null): void {
    workspaceId = id
}

export type MintResult = 'ok' | 'signed-out' | 'error'

/** Asks the server for a portal token. */
export async function mintToken(): Promise<MintResult> {
    try {
        const { data } = await axios.post<{ token: string }>('/dms/app/token', null, {
            headers: { Accept: 'application/json' },
        })
        token = data.token

        return 'ok'
    } catch (caught) {
        token = null

        return axios.isAxiosError(caught) && caught.response?.status === 401 ? 'signed-out' : 'error'
    }
}

/**
 * Sends the person through Magna's own sign-in. The portal's route sits behind
 * the `auth` middleware, so loading it again lands on the login page and comes
 * straight back afterwards.
 */
export function signIn(): void {
    window.location.assign('/dms/')
}

http.interceptors.request.use((config) => {
    if (token !== null) {
        config.headers.Authorization = `Bearer ${token}`
    }

    if (workspaceId !== null) {
        config.headers['X-Workspace-Id'] = workspaceId
    }

    return config
})

http.interceptors.response.use(
    (response) => response,
    async (error: AxiosError) => {
        const original = error.config as (typeof error.config & { retried?: boolean }) | undefined

        if (error.response?.status === 401 && original !== undefined && original.retried !== true) {
            original.retried = true
            refreshing ??= mintToken().finally(() => {
                refreshing = null
            })

            if ((await refreshing) === 'ok') {
                return http.request(original)
            }

            signIn()
        }

        throw error
    },
)

/** The first thing worth showing a person about a failed request. */
export function errorMessage(caught: unknown, fallback = 'Something went wrong.'): string {
    if (axios.isAxiosError(caught)) {
        const body = caught.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined
        const firstField = body?.errors === undefined ? undefined : Object.values(body.errors)[0]?.[0]

        return firstField ?? body?.message ?? fallback
    }

    return fallback
}

export function isNotFound(caught: unknown): boolean {
    return axios.isAxiosError(caught) && caught.response?.status === 404
}

export function isForbidden(caught: unknown): boolean {
    return axios.isAxiosError(caught) && caught.response?.status === 403
}
