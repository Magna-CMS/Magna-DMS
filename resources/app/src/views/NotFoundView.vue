<template>
    <section class="glass-panel p-10 text-center">
        <h1 class="text-lg font-bold">Nothing here</h1>
        <p class="mt-2 text-[13px] text-slate-500">That page does not exist.</p>
        <RouterLink class="btn btn-primary mt-5 inline-flex" :to="{ name: 'files' }">
            Back to your files
        </RouterLink>
    </section>
</template>
