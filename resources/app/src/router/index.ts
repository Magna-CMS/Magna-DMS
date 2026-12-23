import { createRouter, createWebHistory } from 'vue-router'

import { useAuthStore } from '@/stores/auth'

/**
 * Every path under /dms is this app; the server answers them all with the same
 * shell, so a deep link and a refresh land on the right screen.
 */
export const router = createRouter({
    history: createWebHistory('/dms/'),
    routes: [
        { path: '/', name: 'files', component: () => import('@/views/BrowseView.vue') },
        { path: '/folder/:folder', name: 'folder', component: () => import('@/views/BrowseView.vue') },
        { path: '/document/:document', name: 'document', component: () => import('@/views/DocumentView.vue') },
        { path: '/recycle-bin', name: 'recycle-bin', component: () => import('@/views/RecycleBinView.vue') },
        { path: '/people', name: 'people', component: () => import('@/views/MembersView.vue') },
        { path: '/workspaces', name: 'workspaces', component: () => import('@/views/WorkspacesView.vue') },
        { path: '/forbidden', name: 'forbidden', component: () => import('@/views/ForbiddenView.vue') },
        { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('@/views/NotFoundView.vue') },
    ],
    scrollBehavior: () => ({ top: 0 }),
})

router.beforeEach(async (to) => {
    const auth = useAuthStore()

    if (! auth.ready && ! (await auth.load())) {
        return true
    }

    // Nobody can browse files without a workspace: send them to make one.
    if (auth.workspaceId === null && to.name !== 'workspaces') {
        return { name: 'workspaces' }
    }

    return true
})

