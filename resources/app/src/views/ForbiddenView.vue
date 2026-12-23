<template>
    <section class="glass-panel p-10 text-center">
        <h1 class="text-lg font-bold">Not your screen</h1>
        <p class="mt-2 text-[13px] text-slate-500">
            Your role does not include this. Ask a workspace owner or admin if you think it should.
        </p>
        <RouterLink class="btn btn-primary mt-5 inline-flex" :to="{ name: 'files' }">
            Back to your files
        </RouterLink>
    </section>
</template>
