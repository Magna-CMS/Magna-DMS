<script setup lang="ts">
import { ArrowLeft } from 'lucide-vue-next'
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'

/**
 * Back, for the installed app.
 *
 * A PWA window has no address bar and no back key, so somebody who has drilled
 * into a document has no way out but the dock. It sits on the breadcrumb line
 * rather than in the header: the crumbs already say where you are, and the way
 * back belongs beside them rather than in the app's chrome, where it read as
 * part of the brand.
 *
 * Absent on whichever screen is the portal's front page, which is where back
 * would land anyway.
 */
const route = useRoute()
const router = useRouter()

/**
 * The front page, whichever portal this is.
 *
 * The two name it differently and the router only knows one of them. Pushing a
 * name the router has never heard of does not fail quietly — it throws while
 * navigating, so a Back button that worked in one portal was a dead end in the
 * other. Asked of the router rather than assumed.
 */
const homeRoute = computed(() => (router.hasRoute('dashboard') ? 'dashboard' : 'home'))

const visible = computed(() => route.name !== homeRoute.value)

async function goBack(): Promise<void> {
    // Nothing behind this tab — a deep link opened from an expiry email, or a
    // fresh app window. Back becomes "up to the front page" rather than a
    // button that does nothing.
    if (window.history.state?.back == null) {
        await router.push({ name: homeRoute.value })

        return
    }

    router.back()
}
</script>

<template>
    <button v-if="visible" class="back-button" type="button" @click="goBack">
        <ArrowLeft :size="15" aria-hidden="true" />
        Back
    </button>
</template>
