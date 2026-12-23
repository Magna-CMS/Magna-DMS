export interface Wrapped<T> {
    data: T
}

export interface PageMeta {
    current_page: number
    last_page: number
    per_page: number
    total: number
}

export interface Paged<T> {
    data: T[]
    meta: PageMeta
}

/** What the caller may do with a node; each level includes the ones before it. */
export type Permission = 'view' | 'upload' | 'edit' | 'manage'

export type Role = 'owner' | 'admin' | 'member'

export interface Crumb {
    id: string
    name: string
}

export interface Folder {
    id: string
    parent_id: string | null
    name: string
    system_key: string | null
    permission: Permission | null
    created_at: string | null
}

export interface DocumentVersion {
    id: string
    version_number: number
    file_name: string
    file_size: number
    mime_type: string | null
    sha256: string
    change_summary: string | null
    created_at: string | null
}

export interface DmsDocument {
    id: string
    folder_id: string
    title: string
    description: string | null
    document_type: string | null
    current_version: DocumentVersion | null
    permission: Permission | null
    created_at: string | null
    updated_at: string | null
}

export interface WorkspaceSummary {
    id: string
    name: string
    role: Role
}

export interface Me {
    user: { id: string; name: string; email: string }
    current_workspace_id: string | null
    workspaces: WorkspaceSummary[]
}

export interface Member {
    user_id: string
    name: string | null
    email: string | null
    role: Role
    joined_at: string | null
}

export interface AssignmentRow {
    user_id: string
    permission: Permission
    assigned_by: string | null
}

export interface Usage {
    files: { used: number; limit: number | null }
    storage_bytes: { used: number; limit: number | null }
}
