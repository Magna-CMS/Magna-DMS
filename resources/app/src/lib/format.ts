export function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`
    }

    const units = ['KB', 'MB', 'GB', 'TB']
    let value = bytes / 1024
    let unit = 0

    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024
        unit++
    }

    return `${value >= 100 ? Math.round(value) : value.toFixed(1)} ${units[unit]}`
}

export function formatDay(iso: string | null): string {
    if (iso === null) {
        return ''
    }

    return new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' })
}

export function formatDateTime(iso: string | null): string {
    if (iso === null) {
        return ''
    }

    return new Date(iso).toLocaleString(undefined, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    })
}

const ORDER = ['view', 'upload', 'edit', 'manage']

/** Whether a permission level reaches at least the one needed. */
export function reaches(have: string | null | undefined, need: string): boolean {
    return have !== null && have !== undefined && ORDER.indexOf(have) >= ORDER.indexOf(need)
}
