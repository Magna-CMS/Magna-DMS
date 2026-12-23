import { fileURLToPath, URL } from 'node:url'

import tailwindcss from '@tailwindcss/vite'
import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'

/**
 * The portal is served by the plugin itself, from /dms.
 *
 * Output goes to the plugin's public/app directory and is committed, so a Magna
 * install never needs Node to run the portal.
 */
export default defineConfig({
    base: '/dms/app/',

    plugins: [vue(), tailwindcss()],

    resolve: {
        alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
    },

    build: {
        outDir: fileURLToPath(new URL('../../public/app', import.meta.url)),
        emptyOutDir: true,
        chunkSizeWarningLimit: 700,
    },

    server: {
        port: 5174,
        proxy: {
            '/api': { target: 'https://magna-cms.test', changeOrigin: true, secure: false },
            '/dms/app/token': { target: 'https://magna-cms.test', changeOrigin: true, secure: false },
        },
    },
})
