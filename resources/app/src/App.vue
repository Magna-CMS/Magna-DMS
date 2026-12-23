<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'

import AppShell from '@/components/AppShell.vue'
import ToastStack from '@/components/ToastStack.vue'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const route = useRoute()

const bare = computed(() => route.meta.bare === true)
</script>

<template>
    <p v-if="auth.failed" class="p-10 text-center text-[14px]" style="color: var(--text-muted)">
        The portal could not reach the server. Reload the page to try again.
    </p>

    <template v-else-if="auth.ready">
        <RouterView v-if="bare" />

        <AppShell v-else>
            <RouterView />
        </AppShell>
    </template>

    <ToastStack />
</template>
